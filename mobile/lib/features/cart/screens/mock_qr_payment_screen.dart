import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/server_countdown_timer.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../orders/models/order_model.dart';
import '../../orders/repositories/order_fulfillment_repository.dart';
import '../../orders/screens/order_cancellation_dialog.dart';
import '../../orders/viewmodels/buyer_order_view_model.dart';
import '../models/payment_session_model.dart';
import '../viewmodels/cart_view_model.dart';
import '../viewmodels/payment_view_model.dart';
import '../widgets/checkout_progress_stepper.dart';

/// M-PM-01: Mock QR Payment Screen.
/// Locally generated demo QR. Not VietQR and not for real transfers.
class MockQrPaymentScreen extends ConsumerStatefulWidget {
  final int paymentId;
  final PaymentSessionModel? initialSession;

  const MockQrPaymentScreen({
    super.key,
    required this.paymentId,
    this.initialSession,
  });

  @override
  ConsumerState<MockQrPaymentScreen> createState() =>
      _MockQrPaymentScreenState();
}

enum _PaymentMethodOption { vnpay, bankQr }

class _MockQrPaymentScreenState extends ConsumerState<MockQrPaymentScreen> {
  Timer? _statusPollingTimer;
  bool _isPollingStatus = false;
  bool _isLaunchingVnPay = false;
  bool _hasNavigatedAfterPaid = false;
  bool _isPaymentExpiredLocally = false;
  bool _hasSyncedExpiryWithServer = false;
  bool _hasShownExpiredSnackBar = false;
  _PaymentMethodOption _selectedMethod = _PaymentMethodOption.vnpay;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final vm = ref.read(paymentViewModelProvider);
      if (widget.initialSession != null &&
          widget.initialSession!.paymentId > 0) {
        vm.setSuccess(widget.initialSession!);
      } else {
        vm.loadPayment(widget.paymentId);
      }
      _startStatusPolling();
    });
  }

  @override
  void didUpdateWidget(covariant MockQrPaymentScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.paymentId != widget.paymentId) {
      _hasNavigatedAfterPaid = false;
      _isPaymentExpiredLocally = false;
      _hasSyncedExpiryWithServer = false;
      _hasShownExpiredSnackBar = false;
      _selectedMethod = _PaymentMethodOption.vnpay;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        final vm = ref.read(paymentViewModelProvider);
        if (widget.initialSession != null &&
            widget.initialSession!.paymentId == widget.paymentId) {
          vm.setSuccess(widget.initialSession!);
        } else {
          vm.loadPayment(widget.paymentId);
        }
        _startStatusPolling();
      });
    }
  }

  @override
  void dispose() {
    _stopStatusPolling();
    super.dispose();
  }

  bool _isSessionExpired(PaymentSessionModel session) {
    if (session.isPaid) return false;
    if (session.isExpiredOrCancelled || _isPaymentExpiredLocally) return true;
    if (session.remainingPaymentSeconds != null &&
        session.remainingPaymentSeconds! <= 0) {
      return true;
    }
    final now = session.usesLocalAnchorClock
        ? DateTime.now()
        : ServerTimeService.instance.now();
    return !session.effectivePaymentDeadline.isAfter(now);
  }

  void _startStatusPolling() {
    _stopStatusPolling();
    final currentSession =
        ref.read(paymentViewModelProvider).state.data ?? widget.initialSession;
    if (currentSession != null &&
        (currentSession.isPaid ||
            currentSession.isFailed ||
            _isSessionExpired(currentSession))) {
      return;
    }
    _statusPollingTimer = Timer.periodic(
      const Duration(seconds: 3),
      (_) => _pollPaymentStatus(),
    );
  }

  void _stopStatusPolling() {
    _statusPollingTimer?.cancel();
    _statusPollingTimer = null;
  }

  void _handlePaymentExpired(PaymentSessionModel session) {
    if (!mounted) return;
    final currentVm = ref.read(paymentViewModelProvider);
    final latestSession = currentVm.state.data ?? session;
    if (currentVm.isSimulating || latestSession.isPaid) {
      return;
    }

    _stopStatusPolling();

    if (!_isPaymentExpiredLocally) {
      setState(() {
        _isPaymentExpiredLocally = true;
      });
    }

    if (!_hasShownExpiredSnackBar) {
      _hasShownExpiredSnackBar = true;
      final message = latestSession.isAuctionOrder
          ? 'Đã quá hạn thanh toán 5 phút. Đơn hàng đã tự động huỷ.'
          : 'Đơn hàng đã hết hạn thanh toán và đã tự động huỷ.';
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(message),
            backgroundColor: AppColors.priceCrimson,
            duration: const Duration(seconds: 4),
          ),
        );
    }

    if (!_hasSyncedExpiryWithServer && latestSession.paymentId > 0) {
      _hasSyncedExpiryWithServer = true;
      unawaited(currentVm.pollPaymentStatus(latestSession.paymentId));
    }
  }

  void _navigateBackAfterExpiry() {
    _stopStatusPolling();
    if (Navigator.of(context).canPop()) {
      Navigator.of(context).pop();
      return;
    }
    final router = GoRouter.maybeOf(context);
    if (router != null) {
      router.go(AppRoutes.myPurchases);
    }
  }

  Future<void> _pollPaymentStatus() async {
    if (!mounted || _isPollingStatus || _hasNavigatedAfterPaid) return;

    final vm = ref.read(paymentViewModelProvider);
    final currentSession = vm.state.data;
    if (vm.isSimulating || currentSession == null) return;
    if (currentSession.isPaid ||
        currentSession.isFailed ||
        _isSessionExpired(currentSession)) {
      _stopStatusPolling();
      if (_isSessionExpired(currentSession) && !currentSession.isPaid) {
        _handlePaymentExpired(currentSession);
      }
      return;
    }

    final targetPaymentId = currentSession.paymentId > 0
        ? currentSession.paymentId
        : widget.paymentId;
    if (targetPaymentId <= 0) return;

    _isPollingStatus = true;
    try {
      final latest = await vm.pollPaymentStatus(targetPaymentId);
      if (!mounted || _hasNavigatedAfterPaid || latest == null) return;

      if (latest.isPaid || latest.orderStatus == 'PAID') {
        _handlePaymentConfirmed(latest);
      } else if (latest.isFailed) {
        _stopStatusPolling();
      } else if (_isSessionExpired(latest)) {
        _handlePaymentExpired(latest);
      }
    } finally {
      _isPollingStatus = false;
    }
  }

  void _handlePaymentConfirmed(PaymentSessionModel confirmedSession) {
    if (!mounted || _hasNavigatedAfterPaid) return;
    _hasNavigatedAfterPaid = true;
    _stopStatusPolling();
    _refreshCartAndOrdersAfterPayment();

    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text('Thanh toán thành công!'),
        backgroundColor: AppColors.pineDeep,
      ),
    );

    if (confirmedSession.orderId > 0) {
      context.pushReplacement(
        AppRoutes.orderDetailPath(confirmedSession.orderId),
      );
    } else {
      context.pushReplacement(
        AppRoutes.paymentSuccessPath(confirmedSession.paymentId),
        extra: confirmedSession,
      );
    }
  }

  Future<void> _openVnPayUrl(String rawUrl) async {
    final uri = Uri.tryParse(rawUrl.trim());
    if (uri == null || (uri.scheme != 'https' && uri.scheme != 'http')) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Liên kết thanh toán VNPay không hợp lệ.'),
            backgroundColor: AppColors.priceCrimson,
          ),
        );
      }
      return;
    }

    setState(() => _isLaunchingVnPay = true);
    try {
      final launched = await launchUrl(
        uri,
        mode: LaunchMode.externalApplication,
      );
      if (!launched && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'Không thể mở trang thanh toán VNPay. Vui lòng thử lại.',
            ),
            backgroundColor: AppColors.priceCrimson,
          ),
        );
      }
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'Không thể mở trình duyệt cho VNPay trên thiết bị này.',
            ),
            backgroundColor: AppColors.priceCrimson,
          ),
        );
      }
    } finally {
      if (mounted) {
        setState(() => _isLaunchingVnPay = false);
      }
    }
  }

  void _refreshCartAndOrdersAfterPayment() {
    try {
      final container = ProviderScope.containerOf(context, listen: false);
      if (container.exists(cartViewModelProvider)) {
        ref.read(cartViewModelProvider).loadCart(silent: true);
      }
      if (container.exists(buyerOrderViewModelProvider)) {
        ref.read(buyerOrderViewModelProvider).loadPurchases(refresh: true);
      }
    } catch (_) {
      // Safe fallback in isolated widget tests without full ProviderScope state.
    }
  }

  Future<void> _handleCancelOrder(PaymentSessionModel session) async {
    if (session.orderId <= 0) return;

    final pendingOrder = OrderModel(
      id: session.orderId,
      orderCode: session.orderCode,
      buyerId: 0,
      buyerName: '',
      sellerId: 0,
      shopName: '',
      recipientName: '',
      recipientPhone: '',
      fullAddress: '',
      orderStatus: 'PENDING_PAYMENT',
      paymentStatus: session.paymentStatus,
      escrowStatus: session.escrowStatus,
      disputeStatus: 'NONE',
      itemSubtotal: session.amount,
      buyerProtectionFee: 0.0,
      totalAmount: session.amount,
      sellerNetPayout: session.amount,
      paymentId: session.paymentId,
    );

    final confirmed = await OrderCancellationDialog.show(
      context,
      order: pendingOrder,
      onConfirmCancel: (reason) async {
        await ref
            .read(orderFulfillmentRepositoryProvider)
            .cancelOrder(session.orderId, reason: reason);
      },
    );

    if (confirmed != true || !mounted) return;

    _hasNavigatedAfterPaid = true;
    _stopStatusPolling();
    _refreshCartAndOrdersAfterPayment();

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        backgroundColor: AppColors.pineDeep,
        duration: const Duration(seconds: 4),
        content: Text(
          'Đã huỷ đơn hàng ${session.orderCode} thành công. Bạn có thể mua lại trong mục Đơn mua của tôi.',
        ),
      ),
    );

    final router = GoRouter.maybeOf(context);
    if (router != null) {
      router.go('${AppRoutes.myPurchases}?tab=CANCELLED');
    } else if (Navigator.of(context).canPop()) {
      Navigator.of(context).pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(paymentViewModelProvider);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        title: const Text('Thanh toán đơn hàng'),
        elevation: 0,
        backgroundColor: AppColors.canvasParchment,
        foregroundColor: AppColors.textCharcoal,
      ),
      body: SafeArea(
        child: vm.state.when(
          initial: () => const _LoadingView(),
          loading: () => const _LoadingView(),
          error: (msg, err) => RetroErrorRetryView(
            errorMessage: msg,
            onRetry: () => ref
                .read(paymentViewModelProvider)
                .loadPayment(widget.paymentId),
          ),
          empty: (msg) => RetroEmptyStateView(
            title: 'Không tìm thấy phiên',
            message: msg ?? 'Không tìm thấy thông tin phiên thanh toán.',
            actionLabel: 'Quay lại',
            onAction: () => context.pop(),
          ),
          success: (session) => _buildPaymentBody(session, vm),
        ),
      ),
    );
  }

  Widget _buildPaymentBody(PaymentSessionModel session, PaymentViewModel vm) {
    final isExpired = _isSessionExpired(session);
    final canCancelOrder =
        session.orderId > 0 &&
        !session.isPaid &&
        !session.isFailed &&
        !isExpired;

    return ListView(
      padding: const EdgeInsets.fromLTRB(
        DesignTokens.spaceLg,
        DesignTokens.spaceSm,
        DesignTokens.spaceLg,
        DesignTokens.space3xl,
      ),
      children: [
        const CheckoutProgressStepper(currentStep: 3),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildPaymentSummary(session),
        if (isExpired) ...[
          const SizedBox(height: DesignTokens.spaceLg),
          _buildExpiredNoticeCard(session),
        ],
        const SizedBox(height: DesignTokens.spaceLg),
        _buildPaymentMethodSelector(),
        const SizedBox(height: DesignTokens.spaceLg),
        AnimatedSwitcher(
          duration: const Duration(milliseconds: 220),
          switchInCurve: Curves.easeOutCubic,
          switchOutCurve: Curves.easeInCubic,
          child: _selectedMethod == _PaymentMethodOption.vnpay
              ? KeyedSubtree(
                  key: const ValueKey('payment_content_vnpay'),
                  child: _buildVnPayPanel(session, vm),
                )
              : KeyedSubtree(
                  key: const ValueKey('payment_content_bank_qr'),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      _buildQrPanel(session),
                      const SizedBox(height: DesignTokens.spaceLg),
                      _buildTransferDetails(session),
                      const SizedBox(height: DesignTokens.spaceLg),
                      _buildDemoPanel(session, vm),
                    ],
                  ),
                ),
        ),
        if (canCancelOrder) ...[
          const SizedBox(height: DesignTokens.spaceLg),
          _buildCancelOrderSection(session),
        ],
      ],
    );
  }

  Widget _buildExpiredNoticeCard(PaymentSessionModel session) {
    final message = session.isAuctionOrder
        ? 'Đã quá hạn thanh toán 5 phút. Đơn hàng đã tự động huỷ.'
        : 'Đơn hàng đã hết hạn thanh toán và đã tự động huỷ.';

    return Container(
      key: const Key('payment_expired_notice_card'),
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      decoration: BoxDecoration(
        color: AppColors.priceCrimsonSoft,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.priceCrimsonBorder, width: 1.4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Icon(
                Icons.timer_off_rounded,
                color: AppColors.priceCrimson,
                size: 22,
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Hết hạn thanh toán',
                      style: AppTypography.headingSmall.copyWith(
                        color: AppColors.priceCrimson,
                        fontSize: 15,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      message,
                      style: AppTypography.bodySmall.copyWith(
                        color: AppColors.textCharcoal,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: DesignTokens.spaceMd),
          SizedBox(
            height: 46,
            child: ElevatedButton.icon(
              key: const Key('btn_payment_expired_back'),
              onPressed: _navigateBackAfterExpiry,
              icon: const Icon(Icons.arrow_back_rounded, size: 18),
              label: const Text(
                'Quay lại',
                style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.pineDeep,
                foregroundColor: Colors.white,
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildCancelOrderSection(PaymentSessionModel session) {
    return SizedBox(
      width: double.infinity,
      height: 48,
      child: OutlinedButton.icon(
        key: const Key('btn_cancel_payment_order'),
        icon: const Icon(Icons.cancel_outlined, size: 18),
        label: const Text(
          'Huỷ đơn hàng',
          style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5),
        ),
        style: OutlinedButton.styleFrom(
          foregroundColor: AppColors.priceCrimson,
          side: const BorderSide(color: AppColors.priceCrimson, width: 1.2),
          shape: const StadiumBorder(),
        ),
        onPressed: () => _handleCancelOrder(session),
      ),
    );
  }

  Widget _buildPaymentMethodSelector() {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.payments_outlined,
                color: AppColors.pineDeep,
                size: 20,
              ),
              const SizedBox(width: 8),
              Text(
                'Phương thức thanh toán',
                style: AppTypography.headingSmall.copyWith(
                  color: AppColors.pineDeep,
                  fontSize: 15.5,
                ),
              ),
            ],
          ),
          const SizedBox(height: DesignTokens.spaceMd),
          _buildPaymentMethodCard(
            key: const Key('payment_method_vnpay'),
            option: _PaymentMethodOption.vnpay,
            icon: Icons.account_balance_wallet_outlined,
            title: 'Cổng thanh toán VNPay',
            subtitle: 'Thanh toán qua thẻ nội địa / VNPay',
            badgeText: 'Mặc định',
          ),
          const SizedBox(height: DesignTokens.spaceSm),
          _buildPaymentMethodCard(
            key: const Key('payment_method_bank_qr'),
            option: _PaymentMethodOption.bankQr,
            icon: Icons.qr_code_2_rounded,
            title: 'Chuyển khoản ngân hàng (QR)',
            subtitle: 'Quét mã QR ngân hàng',
          ),
        ],
      ),
    );
  }

  Widget _buildPaymentMethodCard({
    required Key key,
    required _PaymentMethodOption option,
    required IconData icon,
    required String title,
    required String subtitle,
    String? badgeText,
  }) {
    final isSelected = _selectedMethod == option;
    return Material(
      color: Colors.transparent,
      child: InkWell(
        key: key,
        borderRadius: DesignTokens.borderRadiusLg,
        onTap: () {
          if (_selectedMethod != option) {
            setState(() => _selectedMethod = option);
          }
        },
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(
            horizontal: DesignTokens.spaceMd,
            vertical: 12,
          ),
          decoration: BoxDecoration(
            color: isSelected
                ? AppColors.creamBadgeSoft
                : AppColors.canvasParchment.withValues(alpha: 0.45),
            borderRadius: DesignTokens.borderRadiusLg,
            border: Border.all(
              color: isSelected ? AppColors.pineDeep : AppColors.borderWarm,
              width: isSelected ? 1.8 : 1.0,
            ),
          ),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: isSelected
                      ? AppColors.pineDeep
                      : AppColors.creamBadgeBg,
                  borderRadius: DesignTokens.borderRadiusMd,
                ),
                child: Icon(
                  icon,
                  color: isSelected ? Colors.white : AppColors.pineDeep,
                  size: 20,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(
                            title,
                            style: AppTypography.bodyMedium.copyWith(
                              color: isSelected
                                  ? AppColors.pineDeep
                                  : AppColors.textCharcoal,
                              fontWeight: FontWeight.w700,
                              fontSize: 13.5,
                            ),
                          ),
                        ),
                        if (badgeText != null) ...[
                          const SizedBox(width: 6),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 7,
                              vertical: 2,
                            ),
                            decoration: BoxDecoration(
                              color: isSelected
                                  ? AppColors.ctaTerracotta
                                  : AppColors.creamBadgeBg,
                              borderRadius: DesignTokens.borderRadiusFull,
                            ),
                            child: Text(
                              badgeText,
                              style: TextStyle(
                                color: isSelected
                                    ? Colors.white
                                    : AppColors.creamBadgeText,
                                fontSize: 10,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 2),
                    Text(
                      subtitle,
                      style: AppTypography.caption.copyWith(fontSize: 11.5),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Container(
                width: 22,
                height: 22,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: isSelected
                        ? AppColors.ctaTerracotta
                        : AppColors.borderWarm,
                    width: 2,
                  ),
                ),
                alignment: Alignment.center,
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 160),
                  width: isSelected ? 10 : 0,
                  height: isSelected ? 10 : 0,
                  decoration: const BoxDecoration(
                    color: AppColors.ctaTerracotta,
                    shape: BoxShape.circle,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildVnPayPanel(PaymentSessionModel session, PaymentViewModel vm) {
    final isExpired = _isSessionExpired(session);
    final canLaunchVnPay = !session.isPaid && !session.isFailed && !isExpired;

    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.pineDeep.withValues(alpha: 0.25)),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(9),
                decoration: BoxDecoration(
                  color: AppColors.pineDeep.withValues(alpha: 0.1),
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.account_balance_wallet_outlined,
                  color: AppColors.pineDeep,
                  size: 20,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Cổng thanh toán VNPay Sandbox',
                      style: AppTypography.headingSmall.copyWith(
                        color: AppColors.pineDeep,
                        fontSize: 15,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'Mở trang VNPay ở trình duyệt ngoài, ứng dụng tự động cập nhật sau khi bạn thanh toán.',
                      style: AppTypography.caption.copyWith(fontSize: 11.5),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: DesignTokens.spaceMd),
          if (session.isPaid)
            SizedBox(
              width: double.infinity,
              height: 50,
              child: ElevatedButton.icon(
                icon: const Icon(Icons.receipt_long_rounded, size: 20),
                label: const Text(
                  'Xem chi tiết & Theo dõi đơn hàng',
                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.pineDeep,
                  foregroundColor: Colors.white,
                  shape: const StadiumBorder(),
                ),
                onPressed: () {
                  if (session.orderId > 0) {
                    context.pushReplacement(
                      AppRoutes.orderDetailPath(session.orderId),
                    );
                  } else {
                    context.go(AppRoutes.myPurchases);
                  }
                },
              ),
            )
          else ...[
            SizedBox(
              width: double.infinity,
              height: 50,
              child: ElevatedButton.icon(
                key: const Key('btn_pay_with_vnpay'),
                icon: _isLaunchingVnPay
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: Colors.white,
                        ),
                      )
                    : Icon(
                        isExpired
                            ? Icons.lock_clock_rounded
                            : Icons.open_in_new_rounded,
                        size: 19,
                      ),
                label: Text(
                  isExpired
                      ? 'Đã hết hạn thanh toán'
                      : (_isLaunchingVnPay
                            ? 'Đang mở VNPay...'
                            : 'Thanh toán qua VNPay'),
                  style: const TextStyle(
                    fontWeight: FontWeight.bold,
                    fontSize: 14,
                  ),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.ctaTerracotta,
                  foregroundColor: Colors.white,
                  disabledBackgroundColor: AppColors.borderWarm,
                  disabledForegroundColor: AppColors.textMuted,
                  shape: const StadiumBorder(),
                ),
                onPressed: (!canLaunchVnPay || _isLaunchingVnPay)
                    ? null
                    : () async {
                        if (session.hasPaymentUrl) {
                          await _openVnPayUrl(session.paymentUrl!);
                          return;
                        }
                        final refreshed = await vm.pollPaymentStatus(
                          session.paymentId,
                        );
                        if (!mounted) return;
                        if (refreshed != null && _isSessionExpired(refreshed)) {
                          _handlePaymentExpired(refreshed);
                          return;
                        }
                        if (refreshed != null && refreshed.hasPaymentUrl) {
                          await _openVnPayUrl(refreshed.paymentUrl!);
                        } else {
                          ScaffoldMessenger.of(context).showSnackBar(
                            const SnackBar(
                              content: Text(
                                'Chưa nhận được liên kết thanh toán VNPay. Vui lòng thử lại hoặc chọn Chuyển khoản ngân hàng (QR).',
                              ),
                              backgroundColor: AppColors.priceCrimson,
                            ),
                          );
                        }
                      },
              ),
            ),
            if (canLaunchVnPay) ...[
              const SizedBox(height: DesignTokens.spaceSm),
              Row(
                children: [
                  const Icon(
                    Icons.sync_rounded,
                    size: 15,
                    color: AppColors.verifiedLeaf,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      'Đang tự động kiểm tra trạng thái thanh toán mỗi 3 giây...',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.verifiedLeaf,
                        fontWeight: FontWeight.w600,
                        fontSize: 11.5,
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ],
      ),
    );
  }

  Widget _buildPaymentSummary(PaymentSessionModel session) {
    final isExpired = _isSessionExpired(session);
    final summaryTitle = session.isPaid
        ? 'Đơn hàng đã được thanh toán'
        : (isExpired
              ? 'Đơn hàng đã hết hạn thanh toán'
              : 'Đơn hàng đang chờ thanh toán');
    final statusBadgeLabel = isExpired ? 'EXPIRED' : session.paymentStatus;

    return RetroPineSpotlightContainer(
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                isExpired
                    ? Icons.timer_off_outlined
                    : Icons.lock_outline_rounded,
                color: AppColors.creamBadgeBg,
                size: 18,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  summaryTitle,
                  style: const TextStyle(
                    color: AppColors.creamBadgeBg,
                    fontWeight: FontWeight.w600,
                    fontSize: 13,
                  ),
                ),
              ),
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: isExpired
                      ? AppColors.priceCrimsonSoft
                      : AppColors.creamBadgeBg,
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
                child: Text(
                  statusBadgeLabel,
                  style: TextStyle(
                    color: isExpired
                        ? AppColors.priceCrimson
                        : AppColors.creamBadgeText,
                    fontSize: 10,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.6,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: DesignTokens.spaceLg),
          const Text(
            'Tổng thanh toán',
            style: TextStyle(color: Color(0xFFDCE9D9), fontSize: 13),
          ),
          const SizedBox(height: 4),
          Text(
            VndFormatter.format(session.amount),
            style: AppTypography.priceLarge.copyWith(
              color: Colors.white,
              fontSize: 30,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: DesignTokens.spaceLg),
          Container(
            padding: const EdgeInsets.all(DesignTokens.spaceMd),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.10),
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(color: Colors.white.withValues(alpha: 0.18)),
            ),
            child: Row(
              children: [
                const Icon(
                  Icons.receipt_long_outlined,
                  color: AppColors.creamBadgeBg,
                  size: 18,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    session.orderCode,
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 13,
                    ),
                  ),
                ),
              ],
            ),
          ),
          if (!session.isPaid && !session.isFailed) ...[
            const SizedBox(height: DesignTokens.spaceMd),
            Row(
              children: [
                Icon(
                  isExpired ? Icons.timer_off_outlined : Icons.timer_outlined,
                  color: isExpired ? AppColors.priceCrimsonSoft : AppColors.starGold,
                  size: 19,
                ),
                const SizedBox(width: 7),
                Text(
                  isExpired
                      ? 'Đã hết hạn thanh toán'
                      : (session.isAuctionOrder
                            ? 'Hạn thanh toán (5 phút)'
                            : 'Hạn thanh toán còn lại'),
                  style: const TextStyle(
                    color: Color(0xFFDCE9D9),
                    fontSize: 12,
                  ),
                ),
                const Spacer(),
                ServerCountdownTimer(
                  key: ValueKey('payment_timer_${session.paymentId}'),
                  endsAt: isExpired
                      ? DateTime.fromMillisecondsSinceEpoch(0)
                      : session.effectivePaymentDeadline,
                  showMinutesSecondsOnly: true,
                  customClock: () => session.usesLocalAnchorClock
                      ? DateTime.now()
                      : ServerTimeService.instance.now(),
                  onExpired: () => _handlePaymentExpired(session),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildQrPanel(PaymentSessionModel session) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(
                Icons.qr_code_2_rounded,
                color: AppColors.ctaTerracotta,
                size: 23,
              ),
              const SizedBox(width: 8),
              Text(
                'QUÉT MÃ QR',
                style: AppTypography.headingSmall.copyWith(
                  color: AppColors.pineDeep,
                  fontSize: 15,
                  letterSpacing: 0.8,
                ),
              ),
            ],
          ),
          const SizedBox(height: 5),
          Text(
            'Mã thanh toán dành riêng cho đơn hàng này',
            textAlign: TextAlign.center,
            style: AppTypography.caption.copyWith(fontSize: 12),
          ),
          const SizedBox(height: DesignTokens.spaceLg),
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: DesignTokens.borderRadiusLg,
              border: Border.all(color: AppColors.pineDeep, width: 2),
              boxShadow: DesignTokens.cardElevation,
            ),
            child: QrImageView(
              data: session.qrDisplayData,
              version: QrVersions.auto,
              size: 220,
              backgroundColor: Colors.white,
              errorCorrectionLevel: QrErrorCorrectLevel.M,
            ),
          ),
          const SizedBox(height: DesignTokens.spaceLg),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(DesignTokens.spaceMd),
            decoration: BoxDecoration(
              color: AppColors.creamBadgeSoft,
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(color: AppColors.creamBadgeBorder),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Icon(
                  Icons.info_outline_rounded,
                  color: AppColors.creamBadgeText,
                  size: 19,
                ),
                const SizedBox(width: 9),
                Expanded(
                  child: Text(
                    'QR thanh toán này chỉ phục vụ cho demo app, không áp dụng chuyển khoản thật',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.creamBadgeText,
                      fontWeight: FontWeight.w600,
                      fontSize: 11.5,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildTransferDetails(PaymentSessionModel session) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.description_outlined,
                color: AppColors.pineDeep,
                size: 20,
              ),
              const SizedBox(width: 8),
              Text(
                'Thông tin thanh toán',
                style: AppTypography.headingSmall.copyWith(
                  color: AppColors.pineDeep,
                ),
              ),
            ],
          ),
          const SizedBox(height: DesignTokens.spaceMd),
          const Divider(color: AppColors.borderSubtle),
          _buildCopyRow(label: 'Mã thanh toán', value: session.paymentCode),
          const Divider(color: AppColors.borderSubtle),
          _buildCopyRow(label: 'Mã đơn hàng', value: session.orderCode),
          const Divider(color: AppColors.borderSubtle),
          _buildCopyRow(
            label: 'Nội dung mô phỏng',
            value: session.transferContent,
            highlighted: true,
          ),
        ],
      ),
    );
  }

  Widget _buildCopyRow({
    required String label,
    required String value,
    bool highlighted = false,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: DesignTokens.spaceMd),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: AppTypography.caption.copyWith(fontSize: 11)),
          const SizedBox(height: 5),
          Row(
            children: [
              Expanded(
                child: Text(
                  value,
                  style: AppTypography.bodyMedium.copyWith(
                    color: highlighted
                        ? AppColors.priceCrimson
                        : AppColors.textCharcoal,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              InkWell(
                borderRadius: DesignTokens.borderRadiusFull,
                onTap: () {
                  Clipboard.setData(ClipboardData(text: value));
                  ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(
                      content: Text('Đã sao chép nội dung chuyển khoản!'),
                    ),
                  );
                },
                child: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: AppColors.creamBadgeSoft,
                    shape: BoxShape.circle,
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: const Icon(
                    Icons.copy_rounded,
                    size: 16,
                    color: AppColors.pineDeep,
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildDemoPanel(PaymentSessionModel session, PaymentViewModel vm) {
    final isExpired = _isSessionExpired(session);
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeSoft,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.creamBadgeBorder, width: 1.5),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(9),
                decoration: const BoxDecoration(
                  color: AppColors.creamBadgeBg,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.science_outlined,
                  color: AppColors.creamBadgeText,
                  size: 20,
                ),
              ),
              const SizedBox(width: 10),
              const Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'DEMO MODE',
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 14,
                        letterSpacing: 0.8,
                        color: AppColors.creamBadgeText,
                      ),
                    ),
                    SizedBox(height: 2),
                    Text(
                      'CHẾ ĐỘ TRÌNH DIỄN • THANH TOÁN MÔ PHỎNG',
                      style: TextStyle(
                        fontSize: 10,
                        fontWeight: FontWeight.w600,
                        color: AppColors.creamBadgeText,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            'Các nút bên dưới dùng để mô phỏng kết quả thanh toán trong buổi trình diễn. Không phát sinh giao dịch hoặc dòng tiền thật.',
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.creamBadgeText,
            ),
          ),
          if (vm.simulationMessage != null) ...[
            const SizedBox(height: DesignTokens.spaceMd),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(DesignTokens.spaceMd),
              decoration: BoxDecoration(
                color: AppColors.priceCrimsonSoft,
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(color: AppColors.priceCrimsonBorder),
              ),
              child: Text(
                vm.simulationMessage!,
                style: AppTypography.bodySmall.copyWith(
                  color: AppColors.priceCrimson,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ],
          const SizedBox(height: DesignTokens.spaceLg),
          if (session.isPaid)
            SizedBox(
              width: double.infinity,
              height: 50,
              child: ElevatedButton.icon(
                icon: const Icon(Icons.receipt_long_rounded, size: 20),
                label: const Text(
                  'Xem chi tiết & Theo dõi đơn hàng',
                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.pineDeep,
                  foregroundColor: Colors.white,
                  shape: const StadiumBorder(),
                ),
                onPressed: () {
                  if (session.orderId > 0) {
                    context.pushReplacement(
                      AppRoutes.orderDetailPath(session.orderId),
                    );
                  } else {
                    context.go(AppRoutes.myPurchases);
                  }
                },
              ),
            )
          else ...[
            SizedBox(
              width: double.infinity,
              height: 50,
              child: ElevatedButton.icon(
                key: const Key('btn_simulate_payment_success'),
                icon: vm.isSimulating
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
                  isExpired
                      ? 'Đã hết hạn thanh toán'
                      : (vm.isSimulating
                            ? 'Đang xác nhận thanh toán...'
                            : 'Mô phỏng thanh toán thành công'),
                  style: const TextStyle(
                    fontWeight: FontWeight.bold,
                    fontSize: 14,
                  ),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.pineDeep,
                  foregroundColor: Colors.white,
                  disabledBackgroundColor:
                      AppColors.pineDeep.withValues(alpha: 0.45),
                  shape: const StadiumBorder(),
                ),
                onPressed: (vm.isSimulating || isExpired)
                    ? null
                    : () async {
                        final updated = await vm.simulateSuccess(
                          session.paymentId,
                        );
                        if (updated != null && mounted) {
                          _handlePaymentConfirmed(updated);
                        }
                      },
              ),
            ),
            const SizedBox(height: DesignTokens.spaceSm),
            SizedBox(
              width: double.infinity,
              height: 46,
              child: OutlinedButton.icon(
                key: const Key('btn_simulate_payment_failure'),
                icon: const Icon(Icons.error_outline_rounded, size: 18),
                label: const Text(
                  'Mô phỏng thanh toán thất bại',
                  style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                ),
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.priceCrimson,
                  side: const BorderSide(
                    color: AppColors.priceCrimson,
                    width: 1.2,
                  ),
                  shape: const StadiumBorder(),
                ),
                onPressed: (vm.isSimulating || isExpired)
                    ? null
                    : () async {
                        final failed = await vm.simulateFailure(
                          session.paymentId,
                          reason: 'Giao dịch bị từ chối bởi ngân hàng mô phỏng.',
                        );
                        if (failed != null && mounted) {
                          _stopStatusPolling();
                          context.pushReplacement(
                            AppRoutes.paymentFailurePath(session.paymentId),
                            extra: failed,
                          );
                        }
                      },
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _LoadingView extends StatelessWidget {
  const _LoadingView();

  @override
  Widget build(BuildContext context) {
    return const Center(
      child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
    );
  }
}
