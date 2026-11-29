import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/theme/design_tokens.dart';

/// Shared 3-step checkout progress bar:
/// 1 = Giỏ hàng, 2 = Xác nhận, 3 = Thanh toán.
class CheckoutProgressStepper extends StatelessWidget {
  final int currentStep;

  const CheckoutProgressStepper({
    super.key,
    required this.currentStep,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const Key('checkout_progress_stepper'),
      padding: const EdgeInsets.symmetric(
        horizontal: DesignTokens.spaceSm,
        vertical: DesignTokens.spaceMd,
      ),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Row(
        children: [
          _buildProgressStep(
            number: '1',
            title: 'Giỏ hàng',
            completed: currentStep > 1,
            active: currentStep == 1,
          ),
          _buildProgressConnector(completed: currentStep > 1),
          _buildProgressStep(
            number: '2',
            title: 'Xác nhận',
            completed: currentStep > 2,
            active: currentStep == 2,
          ),
          _buildProgressConnector(completed: currentStep > 2),
          _buildProgressStep(
            number: '3',
            title: 'Thanh toán',
            completed: currentStep > 3,
            active: currentStep == 3,
          ),
        ],
      ),
    );
  }

  Widget _buildProgressStep({
    required String number,
    required String title,
    bool active = false,
    bool completed = false,
  }) {
    final color = active
        ? AppColors.ctaTerracotta
        : completed
            ? AppColors.pineDeep
            : AppColors.textMuted;

    return Expanded(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          AnimatedContainer(
            duration: const Duration(milliseconds: 180),
            width: 32,
            height: 32,
            decoration: BoxDecoration(
              color: completed
                  ? AppColors.pineDeep
                  : active
                      ? AppColors.ctaTerracotta
                      : AppColors.surfaceWarm,
              shape: BoxShape.circle,
              border: active
                  ? Border.all(
                      color: AppColors.ctaTerracotta.withValues(alpha: 0.22),
                      width: 4,
                    )
                  : null,
            ),
            alignment: Alignment.center,
            child: completed
                ? const Icon(Icons.check_rounded, color: Colors.white, size: 17)
                : Text(
                    number,
                    style: TextStyle(
                      color: active ? Colors.white : AppColors.textMuted,
                      fontWeight: FontWeight.w800,
                      fontSize: 12,
                    ),
                  ),
          ),
          const SizedBox(height: 7),
          Text(
            title,
            style: TextStyle(
              fontSize: 11,
              color: color,
              fontWeight: active ? FontWeight.w800 : FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildProgressConnector({bool completed = false}) {
    return Container(
      width: 24,
      height: 2,
      margin: const EdgeInsets.only(bottom: 20),
      decoration: BoxDecoration(
        color: completed ? AppColors.pineDeep : AppColors.borderWarm,
        borderRadius: BorderRadius.circular(2),
      ),
    );
  }
}
