import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/price_breakdown_card.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../catalog/viewmodels/product_detail_view_model.dart';
import '../../orders/utils/inventory_refresh_helper.dart';
import '../../profile/models/user_address_model.dart';
import '../models/cart_item_model.dart';
import '../models/checkout_preview_model.dart';
import '../viewmodels/cart_view_model.dart';
import '../viewmodels/checkout_view_model.dart';
import '../widgets/checkout_progress_stepper.dart';

/// M-OR-01: Order Confirmation & Checkout.
class CheckoutScreen extends ConsumerStatefulWidget {
  final String source;
  final List<int>? cartItemIds;
  final int? productId;
  final int? quantity;

  const CheckoutScreen({
    super.key,
    this.source = 'CART',
    this.cartItemIds,
    this.productId,
    this.quantity,
  });

  @override
  ConsumerState<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends ConsumerState<CheckoutScreen> {
  static const String _outOfStockRefreshedResult = 'OUT_OF_STOCK_REFRESHED';

  final TextEditingController _noteController = TextEditingController();
  bool _isPlaceOrderLocked = false;

  @override
  void initState() {
    super.initState();

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final vm = ref.read(checkoutViewModelProvider);
      vm.resetIdempotencyKey();
      vm.loadCheckoutPreview(
        source: widget.source,
        cartItemIds: widget.cartItemIds,
        productId: widget.productId,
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
        oldWidget.quantity != widget.quantity ||
        !_areIntListsEqual(oldWidget.cartItemIds, widget.cartItemIds);

    if (hasChangedItems) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        final vm = ref.read(checkoutViewModelProvider);
        vm.resetIdempotencyKey();
        vm.loadCheckoutPreview(
          source: widget.source,
          cartItemIds: widget.cartItemIds,
          productId: widget.productId,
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
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(checkoutViewModelProvider);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        centerTitle: false,
        titleSpacing: 16,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Xác nhận đơn hàng',
              style: AppTypography.headingSmall.copyWith(
                fontSize: 18,
                color: AppColors.pineDeep,
              ),
            ),
            Text(
              'Kiểm tra trước khi đặt mua',
              style: AppTypography.caption.copyWith(color: AppColors.textMuted),
            ),
          ],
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
                  cartItemIds: widget.cartItemIds,
                  productId: widget.productId,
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
      child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
    );
  }

  Widget _buildCheckoutBody(
    CheckoutPreviewModel preview,
    CheckoutViewModel vm,
  ) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(
        DesignTokens.spaceMd,
        DesignTokens.spaceSm,
        DesignTokens.spaceMd,
        DesignTokens.spaceXl,
      ),
      children: [
        const CheckoutProgressStepper(currentStep: 2),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildAddressCard(vm.selectedAddress),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildSectionHeading(
          icon: Icons.shopping_bag_outlined,
          title: 'Sản phẩm đặt mua',
          subtitle: '${preview.orderGroups.length} cửa hàng',
        ),
        const SizedBox(height: DesignTokens.spaceSm),
        ...preview.orderGroups.map(_buildOrderStoreGroup),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildPaymentMethodCard(vm),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildOrderNoteCard(vm),
        const SizedBox(height: DesignTokens.spaceMd),
        PriceBreakdownCard(
          itemSubtotal: preview.totalItemSubtotal,
          shippingFee: preview.totalShippingFee,
          customBuyerProtectionFee: preview.totalBuyerProtectionFee,
          customGrandTotalAmount: preview.grandTotalAmount,
          showSellerNetAmount: false,
          showEscrowNotice: false,
        ),
      ],
    );
  }

  Widget _buildSectionHeading({
    required IconData icon,
    required String title,
    String? subtitle,
  }) {
    return Row(
      children: [
        Container(
          width: 34,
          height: 34,
          decoration: BoxDecoration(
            color: AppColors.creamBadgeSoft,
            shape: BoxShape.circle,
            border: Border.all(color: AppColors.creamBadgeBorder),
          ),
          child: Icon(icon, color: AppColors.pineDeep, size: 18),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Text(
            title,
            style: AppTypography.headingSmall.copyWith(
              color: AppColors.pineDeep,
              fontSize: 16,
            ),
          ),
        ),
        if (subtitle != null)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: AppColors.creamBadgeSoft,
              borderRadius: DesignTokens.borderRadiusFull,
              border: Border.all(color: AppColors.creamBadgeBorder),
            ),
            child: Text(
              subtitle,
              style: AppTypography.caption.copyWith(
                fontWeight: FontWeight.w700,
                color: AppColors.creamBadgeText,
              ),
            ),
          ),
      ],
    );
  }

  Widget _buildAddressCard(UserAddressModel? address) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.symmetric(
              horizontal: DesignTokens.spaceMd,
              vertical: 12,
            ),
            decoration: const BoxDecoration(
              color: AppColors.surfaceSection,
              border: Border(bottom: BorderSide(color: AppColors.borderSubtle)),
            ),
            child: Row(
              children: [
                const Icon(
                  Icons.location_on_rounded,
                  color: AppColors.ctaTerracotta,
                  size: 19,
                ),
                const SizedBox(width: 8),
                const Expanded(
                  child: Text(
                    'Địa chỉ nhận hàng',
                    style: TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 14,
                      color: AppColors.pineDeep,
                    ),
                  ),
                ),
                TextButton(
                  key: const Key('btn_change_shipping_address'),
                  onPressed: _openAddressSelection,
                  style: TextButton.styleFrom(
                    foregroundColor: AppColors.ctaTerracotta,
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    minimumSize: const Size(0, 32),
                  ),
                  child: const Text(
                    'Thay đổi',
                    style: TextStyle(fontWeight: FontWeight.w800),
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(DesignTokens.spaceMd),
            child: address != null
                ? _buildAddressInformation(address)
                : _buildMissingAddress(),
          ),
        ],
      ),
    );
  }

  Widget _buildAddressInformation(UserAddressModel address) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(
            color: AppColors.creamBadgeSoft,
            shape: BoxShape.circle,
            border: Border.all(color: AppColors.creamBadgeBorder),
          ),
          child: const Icon(
            Icons.person_outline_rounded,
            color: AppColors.pineDeep,
            size: 20,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 7,
                runSpacing: 5,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(
                    address.recipientName,
                    style: const TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 14.5,
                      color: AppColors.textCharcoal,
                    ),
                  ),
                  if (address.isDefault) _buildDefaultBadge(),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                address.recipientPhone,
                style: AppTypography.bodySmall.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w600,
                ),
              ),
              const SizedBox(height: 6),
              Text(
                address.fullAddress,
                style: AppTypography.bodySmall.copyWith(
                  color: AppColors.textCharcoal,
                  height: 1.45,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildDefaultBadge() {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeBg,
        borderRadius: DesignTokens.borderRadiusFull,
        border: Border.all(color: AppColors.creamBadgeBorder),
      ),
      child: const Text(
        'Mặc định',
        style: TextStyle(
          color: AppColors.creamBadgeText,
          fontSize: 10,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }

  Widget _buildMissingAddress() {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.priceCrimsonSoft,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(color: AppColors.priceCrimsonBorder),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          const Icon(
            Icons.warning_amber_rounded,
            color: AppColors.priceCrimson,
            size: 20,
          ),
          const SizedBox(width: 8),
          const Expanded(
            child: Text(
              'Chưa có địa chỉ nhận hàng. '
              'Vui lòng thêm địa chỉ để tiếp tục.',
              style: TextStyle(
                color: AppColors.priceCrimson,
                fontSize: 12,
                height: 1.4,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          const SizedBox(width: 8),
          ElevatedButton(
            onPressed: _openAddressSelection,
            style: ElevatedButton.styleFrom(
              padding: const EdgeInsets.symmetric(horizontal: 14),
              minimumSize: const Size(0, 36),
            ),
            child: const Text('Thêm'),
          ),
        ],
      ),
    );
  }

  Future<void> _openAddressSelection() async {
    final selected = await context.push<UserAddressModel>(
      '${AppRoutes.addresses}?select=true',
    );
    if (!mounted) return;
    final vm = ref.read(checkoutViewModelProvider);
    if (selected != null) {
      vm.updateShippingAddress(selected);
    } else {
      await vm.loadCheckoutPreview(
        source: widget.source,
        cartItemIds: widget.cartItemIds,
        productId: widget.productId,
        quantity: widget.quantity,
        refreshAddressFromServer: true,
      );
    }
  }

  Widget _buildOrderStoreGroup(CheckoutOrderGroupPreviewModel group) {
    return Container(
      margin: const EdgeInsets.only(bottom: DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _buildStoreHeader(group.shopName),
          ...group.items.asMap().entries.map((entry) {
            final index = entry.key;
            final item = entry.value;

            return Column(
              children: [
                if (index > 0)
                  const Divider(height: 1, color: AppColors.borderSubtle),
                _buildCheckoutProduct(item),
              ],
            );
          }),
        ],
      ),
    );
  }

  Widget _buildStoreHeader(String shopName) {
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: DesignTokens.spaceMd,
        vertical: 12,
      ),
      decoration: const BoxDecoration(
        color: AppColors.surfaceSection,
        border: Border(bottom: BorderSide(color: AppColors.borderSubtle)),
      ),
      child: Row(
        children: [
          Container(
            width: 32,
            height: 32,
            decoration: BoxDecoration(
              gradient: const RadialGradient(
                colors: [
                  AppColors.categoryCircleStart,
                  AppColors.categoryCircleEnd,
                ],
              ),
              shape: BoxShape.circle,
              border: Border.all(color: AppColors.creamBadgeBorder),
            ),
            child: const Icon(
              Icons.storefront_rounded,
              color: AppColors.pineDeep,
              size: 17,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              shopName,
              style: const TextStyle(
                fontWeight: FontWeight.w800,
                fontSize: 13.5,
                color: AppColors.pineDeep,
              ),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          const Icon(
            Icons.chevron_right_rounded,
            color: AppColors.textMuted,
            size: 20,
          ),
        ],
      ),
    );
  }

  Widget _buildCheckoutProduct(CartItemModel item) {
    return Padding(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: DesignTokens.borderRadiusMd,
            child: Container(
              width: 84,
              height: 94,
              color: AppColors.surfaceWarm,
              child: item.primaryImageUrl != null &&
                      item.primaryImageUrl!.isNotEmpty
                  ? CachedNetworkImage(
                      imageUrl: item.primaryImageUrl!,
                      fit: BoxFit.cover,
                      placeholder: (_, _) => const Center(
                        child: Icon(
                          Icons.checkroom_outlined,
                          color: AppColors.primaryVintageBrown,
                          size: 30,
                        ),
                      ),
                      errorWidget: (_, _, _) => const Icon(
                        Icons.image_not_supported_outlined,
                        color: AppColors.textMuted,
                      ),
                    )
                  : const Icon(
                      Icons.checkroom_outlined,
                      color: AppColors.primaryVintageBrown,
                      size: 30,
                    ),
            ),
          ),
          const SizedBox(width: DesignTokens.spaceMd),
          Expanded(
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 94),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.title,
                        style: AppTypography.bodySmall.copyWith(
                          fontWeight: FontWeight.w700,
                          height: 1.35,
                        ),
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      const SizedBox(height: 7),
                      Wrap(
                        crossAxisAlignment: WrapCrossAlignment.center,
                        spacing: 8,
                        runSpacing: 5,
                        children: [
                          if (item.isAuctionItem)
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 8,
                                vertical: 3,
                              ),
                              decoration: BoxDecoration(
                                color: AppColors.pineDeep,
                                borderRadius: DesignTokens.borderRadiusFull,
                                border: Border.all(
                                  color: AppColors.starGold,
                                  width: 0.8,
                                ),
                              ),
                              child: const Text(
                                'Thắng đấu giá',
                                style: TextStyle(
                                  color: AppColors.starGold,
                                  fontSize: 10,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                            ),
                          ConditionBadge(
                            condition: item.condition,
                            isCompact: true,
                          ),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 8,
                              vertical: 3,
                            ),
                            decoration: BoxDecoration(
                              color: AppColors.surfaceWarm,
                              borderRadius: DesignTokens.borderRadiusFull,
                            ),
                            child: Text(
                              'x${item.quantity}',
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textMuted,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(
                    VndFormatter.format(item.itemSubtotal),
                    style: AppTypography.priceSmall.copyWith(
                      color: AppColors.priceCrimson,
                      fontSize: 15,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildPaymentMethodCard(CheckoutViewModel vm) {
    final bool isVietQr = !vm.isCodSelected;
    final bool isCod = vm.isCodSelected;

    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.symmetric(
              horizontal: DesignTokens.spaceMd,
              vertical: 12,
            ),
            decoration: const BoxDecoration(
              color: AppColors.surfaceSection,
              border: Border(bottom: BorderSide(color: AppColors.borderSubtle)),
            ),
            child: const Row(
              children: [
                Icon(
                  Icons.account_balance_wallet_outlined,
                  color: AppColors.pineDeep,
                  size: 19,
                ),
                SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Phương thức thanh toán',
                    style: TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 14,
                      color: AppColors.pineDeep,
                    ),
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(DesignTokens.spaceMd),
            child: Column(
              children: [
                _buildPaymentMethodOptionTile(
                  optionKey: const Key('payment_method_vietqr'),
                  icon: Icons.qr_code_2_rounded,
                  title: 'Chuyển khoản / VietQR',
                  subtitle:
                      'Quét mã QR nhanh chóng. Tiền được tạm giữ an toàn đến khi bạn nhận hàng.',
                  isSelected: isVietQr,
                  onTap: () => vm.selectPaymentMethod(
                    CheckoutViewModel.paymentMethodVietQr,
                  ),
                ),
                const SizedBox(height: 10),
                _buildPaymentMethodOptionTile(
                  optionKey: const Key('payment_method_cod'),
                  icon: Icons.payments_outlined,
                  title: 'Thanh toán trực tiếp bằng tiền mặt (COD)',
                  subtitle:
                      'Thanh toán tiền mặt khi nhận hàng. Xác nhận đơn ngay, bỏ qua bước quét QR.',
                  isSelected: isCod,
                  onTap: () => vm.selectPaymentMethod(
                    CheckoutViewModel.paymentMethodCod,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildPaymentMethodOptionTile({
    required Key optionKey,
    required IconData icon,
    required String title,
    required String subtitle,
    required bool isSelected,
    required VoidCallback onTap,
  }) {
    return Material(
      color: isSelected
          ? AppColors.verifiedLeafBg.withValues(alpha: 0.65)
          : AppColors.canvasParchment,
      borderRadius: DesignTokens.borderRadiusMd,
      child: InkWell(
        key: optionKey,
        borderRadius: DesignTokens.borderRadiusMd,
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            borderRadius: DesignTokens.borderRadiusMd,
            border: Border.all(
              color: isSelected ? AppColors.pineDeep : AppColors.borderWarm,
              width: isSelected ? 1.5 : 1.0,
            ),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: isSelected
                      ? AppColors.pineDeep
                      : AppColors.creamBadgeSoft,
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: isSelected
                        ? AppColors.pineDeep
                        : AppColors.creamBadgeBorder,
                  ),
                ),
                child: Icon(
                  icon,
                  size: 19,
                  color: isSelected ? Colors.white : AppColors.pineDeep,
                ),
              ),
              const SizedBox(width: 11),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: AppTypography.bodySmall.copyWith(
                        fontWeight: FontWeight.w800,
                        color: AppColors.textCharcoal,
                        height: 1.3,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      subtitle,
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                        height: 1.35,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Padding(
                padding: const EdgeInsets.only(top: 2),
                child: Icon(
                  isSelected
                      ? Icons.radio_button_checked_rounded
                      : Icons.radio_button_unchecked_rounded,
                  size: 21,
                  color: isSelected ? AppColors.pineDeep : AppColors.textMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildOrderNoteCard(CheckoutViewModel vm) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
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
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  color: AppColors.creamBadgeSoft,
                  shape: BoxShape.circle,
                  border: Border.all(color: AppColors.creamBadgeBorder),
                ),
                child: const Icon(
                  Icons.chat_bubble_outline_rounded,
                  color: AppColors.pineDeep,
                  size: 17,
                ),
              ),
              const SizedBox(width: 9),
              const Expanded(
                child: Text(
                  'Lời nhắn cho cửa hàng',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 13.5,
                    color: AppColors.pineDeep,
                  ),
                ),
              ),
              Text(
                'Tùy chọn',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _noteController,
            maxLines: 3,
            minLines: 2,
            decoration: InputDecoration(
              hintText: 'VD: Gói hàng cẩn thận giúp mình nhé...',
              hintStyle: AppTypography.bodySmall.copyWith(
                color: AppColors.textMuted,
              ),
              filled: true,
              fillColor: AppColors.canvasParchment,
              border: OutlineInputBorder(
                borderRadius: DesignTokens.borderRadiusMd,
                borderSide: BorderSide.none,
              ),
              enabledBorder: OutlineInputBorder(
                borderRadius: DesignTokens.borderRadiusMd,
                borderSide: const BorderSide(color: AppColors.borderWarm),
              ),
              focusedBorder: OutlineInputBorder(
                borderRadius: DesignTokens.borderRadiusMd,
                borderSide: const BorderSide(
                  color: AppColors.pineDeep,
                  width: 1.4,
                ),
              ),
              contentPadding: const EdgeInsets.all(12),
            ),
            onChanged: (value) {
              vm.orderNote = value.trim();
            },
          ),
        ],
      ),
    );
  }

  Widget _buildBottomActionBar(
    CheckoutPreviewModel preview,
    CheckoutViewModel vm,
  ) {
    final bool hasValidCheckout =
        preview.orderGroups.isNotEmpty &&
        preview.itemsCount > 0 &&
        preview.orderGroups.any((group) => group.items.isNotEmpty) &&
        preview.grandTotalAmount > 0;
    final bool isSubmitting = _isPlaceOrderLocked || vm.isSubmittingOrder;

    return Container(
      padding: const EdgeInsets.fromLTRB(
        DesignTokens.spaceMd,
        12,
        DesignTokens.spaceMd,
        10,
      ),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        border: const Border(top: BorderSide(color: AppColors.borderWarm)),
        boxShadow: DesignTokens.bottomNavElevation,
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
                      fontSize: 11,
                      color: AppColors.textMuted,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    VndFormatter.format(preview.grandTotalAmount),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppTypography.priceLarge.copyWith(
                      color: AppColors.priceCrimson,
                      fontSize: 19,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 12),
            ElevatedButton(
              key: const Key('btn_place_order'),
              onPressed: isSubmitting || !hasValidCheckout
                  ? null
                  : () => _handlePlaceOrder(vm),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.ctaTerracotta,
                foregroundColor: AppColors.textLight,
                disabledBackgroundColor:
                    AppColors.ctaTerracotta.withValues(alpha: 0.5),
                padding: const EdgeInsets.symmetric(
                  horizontal: 20,
                  vertical: 14,
                ),
                elevation: 0,
                shape: const StadiumBorder(),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (isSubmitting)
                    const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        color: Colors.white,
                        strokeWidth: 2,
                      ),
                    )
                  else
                    Icon(
                      vm.isCodSelected
                          ? Icons.check_circle_outline_rounded
                          : Icons.qr_code_2_rounded,
                      size: 19,
                    ),
                  const SizedBox(width: 8),
                  Text(
                    isSubmitting ? 'Đang xử lý' : 'Xác nhận đặt hàng',
                    style: const TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 13.5,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _handlePlaceOrder(CheckoutViewModel vm) async {
    if (_isPlaceOrderLocked || vm.isSubmittingOrder) return;

    setState(() => _isPlaceOrderLocked = true);
    try {
      final session = await vm.placeOrder();
      if (!mounted) return;

      if (session != null && (session.isCod || vm.isCodSelected)) {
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
              backgroundColor: AppColors.pineDeep,
              content: Text(
                'Đặt hàng COD thành công! Đơn hàng đã được xác nhận.',
              ),
              duration: Duration(seconds: 3),
            ),
          );

        if (session.orderId > 0) {
          context.pushReplacement(AppRoutes.orderDetailPath(session.orderId));
        } else {
          context.go(AppRoutes.myPurchases);
        }
      } else if (session != null && session.paymentId > 0) {
        InventoryRefreshHelper.refreshAll(
          ref,
          context,
          productId: widget.productId,
        );
        unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));
        context.pushReplacement(
          AppRoutes.paymentQrPath(session.paymentId),
          extra: session,
        );
      } else if (vm.isOutOfStockConflict) {
        final shouldRefresh = await _showOutOfStockConflictDialog(vm);
        if (shouldRefresh == true && mounted) {
          await _refreshUpstreamAndReturn();
        }
      } else {
        final errText = vm.errorMessage ??
            (vm.isCodSelected
                ? 'Không thể tạo đơn hàng COD. Vui lòng thử lại.'
                : 'Không thể khởi tạo phiên thanh toán QR. Vui lòng thử lại.');
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.priceCrimson,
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
                color: AppColors.priceCrimsonSoft,
                shape: BoxShape.circle,
                border: Border.all(color: AppColors.priceCrimsonBorder),
              ),
              child: const Icon(
                Icons.inventory_2_outlined,
                color: AppColors.priceCrimson,
                size: 19,
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                'Sản phẩm vừa hết hàng',
                style: AppTypography.headingSmall.copyWith(
                  color: AppColors.pineDeep,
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
                backgroundColor: AppColors.ctaTerracotta,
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
