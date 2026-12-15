import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'core/config/env_config.dart';
import 'core/router/app_router.dart';
import 'core/router/app_routes.dart';
import 'core/theme/app_colors.dart';
import 'core/theme/retro_theme.dart';
import 'core/widgets/seasonal_decor_overlay.dart';
import 'features/auth/viewmodels/auth_view_model.dart';
import 'features/auth/widgets/auth_login_bottom_sheet.dart';
import 'features/cart/viewmodels/cart_view_model.dart';

/// Root Application Widget for izithrift (RETRO MARKET).
class IzithriftApp extends ConsumerStatefulWidget {
  const IzithriftApp({super.key});

  static final GlobalKey<ScaffoldMessengerState> scaffoldMessengerKey =
      GlobalKey<ScaffoldMessengerState>(debugLabel: 'rootScaffoldMessenger');

  @override
  ConsumerState<IzithriftApp> createState() => _IzithriftAppState();
}

class _IzithriftAppState extends ConsumerState<IzithriftApp> {
  bool _hasHandledVnPayReturn = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final authVm = ref.read(authViewModelProvider);
      if (!authVm.hasRestoredSession) {
        unawaited(
          authVm.restoreSession().then((_) {
            if (!mounted) return;
            if (authVm.isAuthenticated) {
              _handleVnPayReturnIfPresent();
            }
          }),
        );
        return;
      }
      if (authVm.isAuthenticated) {
        _handleVnPayReturnIfPresent();
      }
    });
  }

  Map<String, String> _extractVnPayReturnParams() {
    final baseQuery = Uri.base.queryParameters;
    if (baseQuery.containsKey('vnpay_status')) {
      return baseQuery;
    }

    final fragment = Uri.base.fragment;
    if (fragment.contains('vnpay_status=')) {
      final fragmentUri = Uri.tryParse(fragment);
      if (fragmentUri != null &&
          fragmentUri.queryParameters.containsKey('vnpay_status')) {
        return fragmentUri.queryParameters;
      }
    }

    final routerQuery =
        AppRouter.router.routeInformationProvider.value.uri.queryParameters;
    if (routerQuery.containsKey('vnpay_status')) {
      return routerQuery;
    }

    return const <String, String>{};
  }

  void _handleVnPayReturnIfPresent() {
    if (_hasHandledVnPayReturn) return;

    final params = _extractVnPayReturnParams();
    final status = params['vnpay_status']?.trim().toLowerCase();
    if (status != 'success' && status != 'failed') return;

    _hasHandledVnPayReturn = true;
    final int? orderId = int.tryParse(params['order_id']?.trim() ?? '');
    final int? parsedOrderCount =
        int.tryParse(params['order_count']?.trim() ?? '');
    final int orderCount = (parsedOrderCount != null && parsedOrderCount > 0)
        ? parsedOrderCount
        : ((orderId != null && orderId > 0) ? 1 : 0);

    if (status == 'success') {
      final bool isMultiOrder = orderCount > 1;
      final String successMessage = isMultiOrder
          ? 'Thanh toán thành công $orderCount đơn hàng!'
          : 'Thanh toán VNPay thành công! Đơn hàng đã chuyển sang Chuẩn bị hàng.';

      AppRouter.router.go(AppRoutes.home);
      if (isMultiOrder) {
        AppRouter.router.push(AppRoutes.myPurchasesPath('PREPARING'));
      } else if (orderId != null && orderId > 0) {
        AppRouter.router.push(AppRoutes.orderDetailPath(orderId));
      } else {
        AppRouter.router.push(AppRoutes.myPurchasesPath('PREPARING'));
      }

      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));
        IzithriftApp.scaffoldMessengerKey.currentState
          ?..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              backgroundColor: AppColors.primary,
              showCloseIcon: true,
              closeIconColor: Colors.white,
              content: Text(successMessage),
              duration: const Duration(seconds: 4),
            ),
          );
      });
    } else {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        IzithriftApp.scaffoldMessengerKey.currentState
          ?..hideCurrentSnackBar()
          ..showSnackBar(
            const SnackBar(
              backgroundColor: AppColors.statusDanger,
              showCloseIcon: true,
              closeIconColor: Colors.white,
              content: Text(
                'Thanh toán VNPay thất bại hoặc đã bị hủy. Vui lòng kiểm tra lại đơn hàng.',
              ),
              duration: Duration(seconds: 4),
            ),
          );
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final hasRestoredSession = ref.watch(
      authViewModelProvider.select((vm) => vm.hasRestoredSession),
    );

    // Wait for session check from storage before mounting Router/Home or firing APIs
    if (!hasRestoredSession) {
      return MaterialApp(
        title: EnvConfig.appName,
        debugShowCheckedModeBanner: false,
        theme: RetroTheme.lightTheme,
        home: const Scaffold(
          backgroundColor: AppColors.canvasParchment,
          body: Center(
            child: CircularProgressIndicator(
              color: AppColors.pineDeep,
            ),
          ),
        ),
      );
    }

    final authVm = ref.read(authViewModelProvider);
    final router = AppRouter.configure(
      authVm,
      hasPendingAuthRedirect: () =>
          ref.read(pendingAuthRedirectProvider) != null,
    );

    return MaterialApp.router(
      title: EnvConfig.appName,
      debugShowCheckedModeBanner: false,
      scaffoldMessengerKey: IzithriftApp.scaffoldMessengerKey,
      routerConfig: router,
      theme: RetroTheme.lightTheme,
      builder: (context, child) {
        return SeasonalDecorOverlay(
          child: child ?? const SizedBox.shrink(),
        );
      },
    );
  }
}
