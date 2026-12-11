import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/error/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../models/seller_bank_account_model.dart';
import '../models/seller_wallet_overview_model.dart';
import '../models/seller_wallet_stats_model.dart';
import '../models/wallet_transaction_model.dart';
import '../viewmodels/seller_hub_view_model.dart';

/// M-SL-08: Seller Wallet Ledger, Bank Accounts, Simulated Withdrawals & Revenue Stats Screen
class SellerWalletLedgerScreen extends ConsumerStatefulWidget {
  const SellerWalletLedgerScreen({super.key});

  @override
  ConsumerState<SellerWalletLedgerScreen> createState() =>
      _SellerWalletLedgerScreenState();
}

class _SellerWalletLedgerScreenState
    extends ConsumerState<SellerWalletLedgerScreen> {
  int _selectedTabIndex = 0; // 0: Biến động ví | 1: Thống kê doanh thu

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(sellerHubViewModelProvider).loadWalletScreenData();
    });
  }

  void _showToast(String message, {bool isError = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            message,
            style: const TextStyle(
              color: Colors.white,
              fontWeight: FontWeight.w600,
            ),
          ),
          backgroundColor:
              isError ? AppColors.priceCrimson : AppColors.pineDeep,
          behavior: SnackBarBehavior.floating,
          shape: RoundedRectangleBorder(
            borderRadius: DesignTokens.borderRadiusMd,
          ),
          margin: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          duration: const Duration(seconds: 3),
        ),
      );
  }

  Future<void> _openBankAccountsSheet() async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => _BankAccountsBottomSheet(
        onToast: _showToast,
      ),
    );
  }

  Future<void> _openWithdrawSheet() async {
    final openBankAfter = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => _WithdrawBottomSheet(
        onToast: _showToast,
        onWithdrawSuccess: () {
          // Ensure Seller Hub refreshes its balance when returning
          ref.read(sellerHubRefreshTickProvider.notifier).state++;
        },
      ),
    );

    if (openBankAfter == true && mounted) {
      await _openBankAccountsSheet();
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerHubViewModelProvider);
    final wallet = vm.walletOverview;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        elevation: 0,
        scrolledUnderElevation: 0,
        title: Text(
          'Sổ Cái Ví & Giao Dịch',
          style: AppTypography.headingMedium.copyWith(fontSize: 19),
        ),
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppColors.ctaTerracotta,
          onRefresh: () =>
              ref.read(sellerHubViewModelProvider).loadWalletScreenData(),
          child: vm.isLoadingWallet && wallet == null
              ? const Center(
                  child: CircularProgressIndicator(color: AppColors.pineDeep),
                )
              : _buildWalletBody(vm, wallet),
        ),
      ),
    );
  }

  Widget _buildWalletBody(
    SellerHubViewModel vm,
    SellerWalletOverviewModel? wallet,
  ) {
    final balance = wallet?.walletBalance ?? 0.0;
    final escrow = wallet?.escrowHeldBalance ?? 0.0;
    final transactions = wallet?.transactions ?? [];
    final defaultBank = vm.defaultBankAccount;

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 36),
      children: [
        // 1. Deep Pine Spotlight Wallet Balance Card
        _buildBalanceCard(balance, escrow),
        if (balance < 0) ...[
          const SizedBox(height: 12),
          _buildNegativeBalanceWarningBanner(),
        ],
        const SizedBox(height: 12),

        // 2. Two side-by-side Action Buttons directly below Balance Card
        _buildQuickActionButtons(
          defaultBank: defaultBank,
          availableBalance: balance,
        ),
        const SizedBox(height: 16),

        // 3. Top-level 2-Tab Switcher (Biến động ví | Thống kê doanh thu)
        _buildMainTabSwitcher(vm),
        const SizedBox(height: 16),

        // 4. Active Tab Content
        if (_selectedTabIndex == 0)
          ..._buildLedgerTabContent(transactions)
        else
          ..._buildStatsTabContent(vm),
      ],
    );
  }

  Widget _buildBalanceCard(double balance, double escrow) {
    final isNegative = balance < 0;

    return RetroPineSpotlightContainer(
      padding: const EdgeInsets.all(18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: isNegative
                      ? const Color(0xFFFCA5A5).withValues(alpha: 0.22)
                      : AppColors.creamBadgeBg.withValues(alpha: 0.16),
                ),
                child: Icon(
                  isNegative
                      ? Icons.warning_amber_rounded
                      : Icons.account_balance_wallet_outlined,
                  color: isNegative
                      ? const Color(0xFFFCA5A5)
                      : AppColors.creamBadgeBg,
                  size: 18,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Số dư ví khả dụng',
                  style: AppTypography.bodyMedium.copyWith(
                    color: AppColors.creamBadgeBg,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              if (isNegative)
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 9,
                    vertical: 3,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.priceCrimson.withValues(alpha: 0.85),
                    borderRadius: DesignTokens.borderRadiusFull,
                    border: Border.all(
                      color: const Color(0xFFFECACA).withValues(alpha: 0.6),
                    ),
                  ),
                  child: const Text(
                    'Đang âm số dư',
                    style: TextStyle(
                      color: Colors.white,
                      fontSize: 10.5,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            VndFormatter.format(balance),
            key: const Key('txt_wallet_available_balance'),
            style: AppTypography.headingLarge.copyWith(
              color: isNegative ? const Color(0xFFFECACA) : AppColors.textLight,
              fontSize: 29,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.09),
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(
                color: AppColors.creamBadgeBg.withValues(alpha: 0.22),
              ),
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Row(
                  children: [
                    const Icon(
                      Icons.lock_clock_outlined,
                      size: 16,
                      color: AppColors.creamBadgeBg,
                    ),
                    const SizedBox(width: 6),
                    Text(
                      'Tạm giữ tiền an toàn:',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textLight.withValues(alpha: 0.88),
                      ),
                    ),
                  ],
                ),
                Text(
                  VndFormatter.format(escrow),
                  style: AppTypography.bodyMedium.copyWith(
                    color: AppColors.creamBadgeBg,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildNegativeBalanceWarningBanner() {
    return Container(
      key: const Key('banner_wallet_negative_balance'),
      width: double.infinity,
      padding: const EdgeInsets.all(13),
      decoration: BoxDecoration(
        color: const Color(0xFFFFF1F2),
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: AppColors.priceCrimson.withValues(alpha: 0.42),
          width: 1.1,
        ),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 32,
            height: 32,
            decoration: const BoxDecoration(
              color: AppColors.priceCrimsonSoft,
              shape: BoxShape.circle,
            ),
            child: const Icon(
              Icons.error_outline_rounded,
              color: AppColors.priceCrimson,
              size: 18,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              'Số dư ví đang âm do khấu trừ hoàn tiền khiếu nại. Tính năng rút tiền tạm khóa và doanh thu đơn mới sẽ tự động bù trừ.',
              style: AppTypography.caption.copyWith(
                color: const Color(0xFF9F1239),
                fontWeight: FontWeight.w600,
                fontSize: 12,
                height: 1.45,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildQuickActionButtons({
    SellerBankAccountModel? defaultBank,
    required double availableBalance,
  }) {
    final bool isWithdrawDisabled = availableBalance <= 0;

    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // Left Button: Tài khoản ngân hàng (white bg, deep green border & icon)
          Expanded(
            child: Material(
              key: const Key('btn_wallet_bank_accounts'),
              color: Colors.white,
              borderRadius: DesignTokens.borderRadiusLg,
              child: InkWell(
                onTap: _openBankAccountsSheet,
                borderRadius: DesignTokens.borderRadiusLg,
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 11,
                  ),
                  decoration: BoxDecoration(
                    borderRadius: DesignTokens.borderRadiusLg,
                    border: Border.all(
                      color: AppColors.pineDeep.withValues(alpha: 0.55),
                      width: 1.3,
                    ),
                    boxShadow: DesignTokens.cardElevation,
                  ),
                  child: Row(
                    children: [
                      Container(
                        width: 34,
                        height: 34,
                        decoration: BoxDecoration(
                          color: AppColors.pineDeep.withValues(alpha: 0.10),
                          borderRadius: DesignTokens.borderRadiusMd,
                        ),
                        child: const Icon(
                          Icons.account_balance_rounded,
                          size: 18,
                          color: AppColors.pineDeep,
                        ),
                      ),
                      const SizedBox(width: 9),
                      Expanded(
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Tài khoản ngân hàng',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppTypography.labelStrong.copyWith(
                                color: AppColors.pineDeep,
                                fontSize: 12.5,
                              ),
                            ),
                            if (defaultBank != null) ...[
                              const SizedBox(height: 2),
                              Text(
                                defaultBank.shortLabel,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: AppTypography.caption.copyWith(
                                  color: AppColors.textMuted,
                                  fontSize: 11,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ] else ...[
                              const SizedBox(height: 2),
                              Text(
                                'Chưa liên kết',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: AppTypography.caption.copyWith(
                                  color: AppColors.textMuted,
                                  fontSize: 11,
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(width: 10),

          // Right Button: Rút tiền (disabled when availableBalance <= 0)
          Expanded(
            child: Material(
              key: const Key('btn_wallet_withdraw'),
              color: isWithdrawDisabled
                  ? const Color(0xFFD6CEC2)
                  : AppColors.ctaTerracotta,
              borderRadius: DesignTokens.borderRadiusLg,
              child: InkWell(
                onTap: isWithdrawDisabled ? null : _openWithdrawSheet,
                borderRadius: DesignTokens.borderRadiusLg,
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 12,
                  ),
                  decoration: BoxDecoration(
                    borderRadius: DesignTokens.borderRadiusLg,
                    boxShadow:
                        isWithdrawDisabled ? null : DesignTokens.cardElevation,
                  ),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(
                        isWithdrawDisabled
                            ? Icons.lock_outline_rounded
                            : Icons.outbox_rounded,
                        size: 20,
                        color: isWithdrawDisabled
                            ? AppColors.textMuted
                            : Colors.white,
                      ),
                      const SizedBox(width: 8),
                      Flexible(
                        child: Text(
                          'Rút tiền',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppTypography.labelStrong.copyWith(
                            color: isWithdrawDisabled
                                ? AppColors.textMuted
                                : Colors.white,
                            fontSize: 14,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildMainTabSwitcher(SellerHubViewModel vm) {
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: AppColors.surfaceWarm,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
      ),
      child: Row(
        children: [
          Expanded(
            child: _buildTabChip(
              key: const Key('tab_wallet_ledger'),
              label: 'Biến động ví',
              icon: Icons.receipt_long_outlined,
              isSelected: _selectedTabIndex == 0,
              onTap: () {
                if (_selectedTabIndex != 0) {
                  setState(() => _selectedTabIndex = 0);
                }
              },
            ),
          ),
          const SizedBox(width: 4),
          Expanded(
            child: _buildTabChip(
              key: const Key('tab_wallet_stats'),
              label: 'Thống kê doanh thu',
              icon: Icons.bar_chart_rounded,
              isSelected: _selectedTabIndex == 1,
              onTap: () {
                if (_selectedTabIndex != 1) {
                  setState(() => _selectedTabIndex = 1);
                  if (vm.walletStats == null && !vm.isLoadingStats) {
                    vm.loadWalletStats();
                  }
                }
              },
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildTabChip({
    Key? key,
    required String label,
    required IconData icon,
    required bool isSelected,
    required VoidCallback onTap,
  }) {
    return Material(
      key: key,
      color: isSelected ? AppColors.pineDeep : Colors.transparent,
      borderRadius: DesignTokens.borderRadiusMd,
      child: InkWell(
        onTap: onTap,
        borderRadius: DesignTokens.borderRadiusMd,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(
                icon,
                size: 16,
                color: isSelected ? Colors.white : AppColors.textMuted,
              ),
              const SizedBox(width: 6),
              Flexible(
                child: Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppTypography.caption.copyWith(
                    color: isSelected ? Colors.white : AppColors.textCharcoal,
                    fontSize: 12.5,
                    fontWeight: isSelected ? FontWeight.w700 : FontWeight.w600,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  // =========================================================================
  // TAB 1: BIẾN ĐỘNG VÍ (IMMUTABLE LEDGER)
  // =========================================================================
  List<Widget> _buildLedgerTabContent(
    List<WalletTransactionModel> transactions,
  ) {
    return [
      // Append-Only Financial Ledger Notice
      Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.verifiedLeafBg,
          borderRadius: DesignTokens.borderRadiusLg,
          border: Border.all(
            color: AppColors.verifiedLeaf.withValues(alpha: 0.35),
          ),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              width: 34,
              height: 34,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: AppColors.surfaceCard,
                border: Border.all(
                  color: AppColors.verifiedLeaf.withValues(alpha: 0.3),
                ),
              ),
              child: const Icon(
                Icons.shield_outlined,
                color: AppColors.verifiedLeaf,
                size: 18,
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                'Sổ cái tài chính bất biến: Mọi biến động số dư và giao dịch Tạm giữ tiền an toàn được lưu vĩnh viễn, không bao giờ sửa đổi hoặc xóa.',
                style: AppTypography.caption.copyWith(
                  color: AppColors.pineDeep,
                  fontWeight: FontWeight.w600,
                  height: 1.45,
                ),
              ),
            ),
          ],
        ),
      ),
      const SizedBox(height: 18),

      // Transactions Section Header
      Row(
        children: [
          const Expanded(
            child: RetroSectionHeader(
              title: 'Lịch sử biến động số dư',
              icon: Icons.receipt_long_outlined,
              iconColor: AppColors.pineDeep,
            ),
          ),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: AppColors.creamBadgeSoft,
              borderRadius: DesignTokens.borderRadiusFull,
              border: Border.all(color: AppColors.creamBadgeBorder),
            ),
            child: Text(
              '${transactions.length} giao dịch',
              style: AppTypography.caption.copyWith(
                color: AppColors.creamBadgeText,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
      const SizedBox(height: 12),

      // Ledger Transaction List
      if (transactions.isEmpty)
        const Padding(
          padding: EdgeInsets.symmetric(vertical: 36),
          child: RetroEmptyStateView(
            title: 'Chưa có biến động',
            message: 'Chưa có biến động giao dịch ví nào.',
            icon: Icons.receipt_long_outlined,
          ),
        )
      else
        ListView.separated(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: transactions.length,
          separatorBuilder: (_, _) => const SizedBox(height: 10),
          itemBuilder: (context, index) =>
              _buildTransactionCard(transactions[index]),
        ),
    ];
  }

  Widget _buildTransactionCard(WalletTransactionModel tx) {
    final isCredit = tx.isCredit;
    final isClawback = tx.isDisputeClawback;
    final prefix = isCredit ? '+' : '-';
    final amountColor = isCredit
        ? AppColors.verifiedLeaf
        : (tx.isWithdrawal ? AppColors.ctaTerracotta : AppColors.priceCrimson);
    final iconBg = isCredit
        ? AppColors.verifiedLeafBg
        : (tx.isWithdrawal
            ? AppColors.ctaTerracottaSoft
            : AppColors.priceCrimsonSoft);

    final statusUpper = tx.status.toUpperCase();
    final Color statusColor;
    final Color statusBg;
    if (statusUpper == 'FAILED') {
      statusColor = AppColors.priceCrimson;
      statusBg = AppColors.priceCrimsonSoft;
    } else if (statusUpper == 'PENDING') {
      statusColor = AppColors.statusWarning;
      statusBg = AppColors.ctaTerracottaSoft;
    } else if (isClawback) {
      statusColor = AppColors.priceCrimson;
      statusBg = AppColors.priceCrimsonSoft;
    } else {
      statusColor = AppColors.verifiedLeaf;
      statusBg = AppColors.verifiedLeafBg;
    }

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: isClawback
              ? AppColors.priceCrimson.withValues(alpha: 0.32)
              : AppColors.borderWarm,
        ),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 38,
            height: 38,
            decoration: BoxDecoration(
              color: iconBg,
              shape: BoxShape.circle,
            ),
            child: Icon(
              isCredit
                  ? Icons.arrow_downward_rounded
                  : (tx.isWithdrawal
                      ? Icons.account_balance_rounded
                      : (isClawback
                          ? Icons.gavel_rounded
                          : Icons.arrow_upward_rounded)),
              size: 19,
              color: amountColor,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        tx.titleLabel,
                        style: AppTypography.labelStrong.copyWith(
                          fontSize: 13.5,
                          color: isClawback
                              ? AppColors.priceCrimson
                              : AppColors.textCharcoal,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      '$prefix${VndFormatter.format(tx.displayAmount)}',
                      style: AppTypography.priceDisplay.copyWith(
                        fontSize: 14.5,
                        color: amountColor,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 4),
                Text(
                  tx.description ?? 'Biến động ví',
                  style: AppTypography.bodySmall.copyWith(
                    color: AppColors.textCharcoal,
                    height: 1.4,
                  ),
                ),
                const SizedBox(height: 8),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Flexible(
                      child: Text(
                        'Mã GD: ${tx.walletTxCode}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                          fontSize: 11,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 2,
                      ),
                      decoration: BoxDecoration(
                        color: statusBg,
                        borderRadius: DesignTokens.borderRadiusFull,
                      ),
                      child: Text(
                        isClawback ? 'Đã khấu trừ' : tx.statusLabel,
                        style: AppTypography.caption.copyWith(
                          color: statusColor,
                          fontWeight: FontWeight.w700,
                          fontSize: 10.5,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 5),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    if (tx.createdAt != null)
                      Text(
                        _formatDateTime(tx.createdAt!),
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                          fontSize: 10.5,
                        ),
                      )
                    else
                      const SizedBox.shrink(),
                    Text(
                      'Sau GD: ${VndFormatter.format(tx.balanceAfter)}',
                      style: AppTypography.caption.copyWith(
                        color: tx.balanceAfter < 0
                            ? AppColors.priceCrimson
                            : AppColors.primaryVintageBrown,
                        fontWeight: FontWeight.w700,
                        fontSize: 11,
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

  // =========================================================================
  // TAB 2: THỐNG KÊ DOANH THU (THÁNG | QUÝ | NĂM + BIỂU ĐỒ CỘT THUẦN FLUTTER)
  // =========================================================================
  List<Widget> _buildStatsTabContent(SellerHubViewModel vm) {
    final stats = vm.walletStats;
    final selectedPeriod = vm.selectedStatsPeriod;

    return [
      // 3-Pill Period Selector: Tháng | Quý | Năm
      Row(
        children: [
          Expanded(
            child: _buildPeriodPill(
              key: const Key('pill_stats_month'),
              label: 'Tháng',
              isSelected: selectedPeriod == 'month',
              onTap: () => vm.loadWalletStats(period: 'month'),
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: _buildPeriodPill(
              key: const Key('pill_stats_quarter'),
              label: 'Quý',
              isSelected: selectedPeriod == 'quarter',
              onTap: () => vm.loadWalletStats(period: 'quarter'),
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: _buildPeriodPill(
              key: const Key('pill_stats_year'),
              label: 'Năm',
              isSelected: selectedPeriod == 'year',
              onTap: () => vm.loadWalletStats(period: 'year'),
            ),
          ),
        ],
      ),
      const SizedBox(height: 14),

      if (vm.isLoadingStats && stats == null)
        const Padding(
          padding: EdgeInsets.symmetric(vertical: 48),
          child: Center(
            child: CircularProgressIndicator(color: AppColors.pineDeep),
          ),
        )
      else if (vm.statsError != null && stats == null)
        RetroErrorRetryView(
          errorMessage: vm.statsError!,
          onRetry: () => vm.loadWalletStats(period: selectedPeriod),
        )
      else ...[
        if (stats != null && stats.periodLabel.isNotEmpty) ...[
          Row(
            children: [
              const Icon(
                Icons.calendar_today_outlined,
                size: 14,
                color: AppColors.textMuted,
              ),
              const SizedBox(width: 6),
              Text(
                'Kỳ thống kê: ${stats.periodLabel}',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w700,
                  fontSize: 12,
                ),
              ),
              if (vm.isLoadingStats) ...[
                const SizedBox(width: 8),
                const SizedBox(
                  width: 12,
                  height: 12,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: AppColors.pineDeep,
                  ),
                ),
              ],
            ],
          ),
          const SizedBox(height: 10),
        ],

        // 3 Clear Metric Cards
        _buildStatsMetricCards(stats ?? const SellerWalletStatsModel()),
        const SizedBox(height: 16),

        // Pure Flutter Bar Chart
        _buildRevenueBarChartCard(stats ?? const SellerWalletStatsModel()),
      ],
    ];
  }

  Widget _buildPeriodPill({
    Key? key,
    required String label,
    required bool isSelected,
    required VoidCallback onTap,
  }) {
    return Material(
      key: key,
      color: isSelected ? AppColors.pineDeep : AppColors.surfaceCard,
      borderRadius: DesignTokens.borderRadiusFull,
      child: InkWell(
        onTap: onTap,
        borderRadius: DesignTokens.borderRadiusFull,
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 9),
          decoration: BoxDecoration(
            borderRadius: DesignTokens.borderRadiusFull,
            border: Border.all(
              color: isSelected ? AppColors.pineDeep : AppColors.borderWarm,
            ),
          ),
          alignment: Alignment.center,
          child: Text(
            label,
            style: AppTypography.caption.copyWith(
              color: isSelected ? Colors.white : AppColors.textCharcoal,
              fontWeight: FontWeight.w700,
              fontSize: 13,
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildStatsMetricCards(SellerWalletStatsModel stats) {
    return Column(
      children: [
        // Card 1: Doanh thu bán hàng (Full-width featured)
        Container(
          width: double.infinity,
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: AppColors.surfaceCard,
            borderRadius: DesignTokens.borderRadiusLg,
            border: Border.all(
              color: AppColors.verifiedLeaf.withValues(alpha: 0.35),
            ),
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: const BoxDecoration(
                  color: AppColors.verifiedLeafBg,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.trending_up_rounded,
                  color: AppColors.verifiedLeaf,
                  size: 20,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Doanh thu bán hàng',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                        fontWeight: FontWeight.w600,
                        fontSize: 12,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      VndFormatter.format(stats.salesRevenue),
                      style: AppTypography.headingMedium.copyWith(
                        color: AppColors.verifiedLeaf,
                        fontSize: 20,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 10),

        // Card 2 & Card 3 side-by-side
        Row(
          children: [
            Expanded(
              child: Container(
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
                        Container(
                          width: 28,
                          height: 28,
                          decoration: BoxDecoration(
                            color: AppColors.pineDeep.withValues(alpha: 0.10),
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.task_alt_rounded,
                            size: 15,
                            color: AppColors.pineDeep,
                          ),
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            'Số đơn hoàn tất',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                              fontWeight: FontWeight.w600,
                              fontSize: 11.5,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Text(
                      '${stats.completedOrdersCount} đơn',
                      style: AppTypography.headingMedium.copyWith(
                        color: AppColors.textCharcoal,
                        fontSize: 17.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Container(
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
                        Container(
                          width: 28,
                          height: 28,
                          decoration: const BoxDecoration(
                            color: AppColors.ctaTerracottaSoft,
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.account_balance_outlined,
                            size: 15,
                            color: AppColors.ctaTerracotta,
                          ),
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            'Đã rút về ngân hàng',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                              fontWeight: FontWeight.w600,
                              fontSize: 11.5,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Text(
                      VndFormatter.format(stats.withdrawnTotal),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.headingMedium.copyWith(
                        color: AppColors.ctaTerracotta,
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _buildRevenueBarChartCard(SellerWalletStatsModel stats) {
    final series = stats.chartSeries;
    double maxVal = 0.0;
    for (final p in series) {
      if (p.revenue > maxVal) maxVal = p.revenue;
      if (p.withdrawn > maxVal) maxVal = p.withdrawn;
    }
    final hasAnyData = maxVal > 0;
    final safeMax = hasAnyData ? maxVal : 1.0;
    const double maxBarHeight = 132.0;

    return Container(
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
              const Icon(
                Icons.bar_chart_rounded,
                size: 18,
                color: AppColors.pineDeep,
              ),
              const SizedBox(width: 7),
              Expanded(
                child: Text(
                  'Biểu đồ doanh thu & rút tiền',
                  style: AppTypography.labelStrong.copyWith(
                    fontSize: 14,
                    color: AppColors.textCharcoal,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),

          // Legend
          Row(
            children: [
              _buildChartLegendItem(
                color: AppColors.verifiedLeaf,
                label: 'Doanh thu',
              ),
              const SizedBox(width: 16),
              _buildChartLegendItem(
                color: AppColors.ctaTerracotta,
                label: 'Đã rút',
              ),
            ],
          ),
          const SizedBox(height: 16),

          if (series.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 28),
              child: Center(
                child: Text(
                  'Chưa có dữ liệu biểu đồ cho kỳ này.',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                  ),
                ),
              ),
            )
          else ...[
            // Pure Flutter Bar Chart (Row + Column + rounded Container)
            Container(
              padding: const EdgeInsets.fromLTRB(8, 12, 8, 8),
              decoration: BoxDecoration(
                color: AppColors.canvasParchment.withValues(alpha: 0.55),
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(color: AppColors.borderSubtle),
              ),
              child: Column(
                children: [
                  SizedBox(
                    height: maxBarHeight + 24,
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: series.map((point) {
                        final revHeight = point.revenue > 0
                            ? (point.revenue / safeMax * maxBarHeight)
                                .clamp(6.0, maxBarHeight)
                            : 3.0;
                        final wdrHeight = point.withdrawn > 0
                            ? (point.withdrawn / safeMax * maxBarHeight)
                                .clamp(6.0, maxBarHeight)
                            : 3.0;

                        return Expanded(
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 4),
                            child: Column(
                              mainAxisAlignment: MainAxisAlignment.end,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  crossAxisAlignment: CrossAxisAlignment.end,
                                  children: [
                                    // Revenue Bar (Green)
                                    Column(
                                      mainAxisAlignment: MainAxisAlignment.end,
                                      children: [
                                        if (point.revenue > 0)
                                          Padding(
                                            padding: const EdgeInsets.only(
                                              bottom: 3,
                                            ),
                                            child: Text(
                                              _formatCompactVnd(point.revenue),
                                              style: TextStyle(
                                                fontSize: 9,
                                                fontWeight: FontWeight.w700,
                                                color: AppColors.verifiedLeaf,
                                              ),
                                            ),
                                          ),
                                        Container(
                                          width: 14,
                                          height: revHeight,
                                          decoration: BoxDecoration(
                                            color: point.revenue > 0
                                                ? AppColors.verifiedLeaf
                                                : AppColors.verifiedLeaf
                                                    .withValues(alpha: 0.22),
                                            borderRadius:
                                                const BorderRadius.vertical(
                                              top: Radius.circular(5),
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(width: 5),
                                    // Withdrawn Bar (Orange)
                                    Column(
                                      mainAxisAlignment: MainAxisAlignment.end,
                                      children: [
                                        if (point.withdrawn > 0)
                                          Padding(
                                            padding: const EdgeInsets.only(
                                              bottom: 3,
                                            ),
                                            child: Text(
                                              _formatCompactVnd(
                                                point.withdrawn,
                                              ),
                                              style: TextStyle(
                                                fontSize: 9,
                                                fontWeight: FontWeight.w700,
                                                color: AppColors.ctaTerracotta,
                                              ),
                                            ),
                                          ),
                                        Container(
                                          width: 14,
                                          height: wdrHeight,
                                          decoration: BoxDecoration(
                                            color: point.withdrawn > 0
                                                ? AppColors.ctaTerracotta
                                                : AppColors.ctaTerracotta
                                                    .withValues(alpha: 0.22),
                                            borderRadius:
                                                const BorderRadius.vertical(
                                              top: Radius.circular(5),
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                        );
                      }).toList(),
                    ),
                  ),
                  const Divider(height: 1, color: AppColors.borderWarm),
                  const SizedBox(height: 7),
                  Row(
                    children: series
                        .map(
                          (point) => Expanded(
                            child: Text(
                              point.label,
                              textAlign: TextAlign.center,
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textCharcoal,
                                fontWeight: FontWeight.w700,
                                fontSize: 11.5,
                              ),
                            ),
                          ),
                        )
                        .toList(),
                  ),
                ],
              ),
            ),
            if (!hasAnyData) ...[
              const SizedBox(height: 10),
              Center(
                child: Text(
                  'Chưa phát sinh doanh thu hoặc giao dịch rút tiền trong kỳ này.',
                  textAlign: TextAlign.center,
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                    fontSize: 11.5,
                  ),
                ),
              ),
            ],
          ],
        ],
      ),
    );
  }

  Widget _buildChartLegendItem({
    required Color color,
    required String label,
  }) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 10,
          height: 10,
          decoration: BoxDecoration(
            color: color,
            borderRadius: BorderRadius.circular(3),
          ),
        ),
        const SizedBox(width: 6),
        Text(
          label,
          style: AppTypography.caption.copyWith(
            color: AppColors.textCharcoal,
            fontWeight: FontWeight.w600,
            fontSize: 12,
          ),
        ),
      ],
    );
  }

  String _formatDateTime(DateTime dt) {
    final local = dt.toLocal();
    return '${local.day.toString().padLeft(2, '0')}/${local.month.toString().padLeft(2, '0')}/${local.year} '
        '${local.hour.toString().padLeft(2, '0')}:${local.minute.toString().padLeft(2, '0')}';
  }

  String _formatCompactVnd(double value) {
    if (value >= 1000000) {
      final millions = value / 1000000;
      final formatted = millions == millions.roundToDouble()
          ? millions.toInt().toString()
          : millions.toStringAsFixed(1).replaceAll('.', ',');
      return '${formatted}tr';
    }
    if (value >= 1000) {
      return '${(value / 1000).round()}k';
    }
    return '${value.round()}đ';
  }
}

// =============================================================================
// BOTTOM SHEET 1: TÀI KHOẢN NGÂN HÀNG (LIÊN KẾT & QUẢN LÝ)
// =============================================================================
class _BankAccountsBottomSheet extends ConsumerStatefulWidget {
  final void Function(String message, {bool isError}) onToast;

  const _BankAccountsBottomSheet({required this.onToast});

  @override
  ConsumerState<_BankAccountsBottomSheet> createState() =>
      _BankAccountsBottomSheetState();
}

class _BankAccountsBottomSheetState
    extends ConsumerState<_BankAccountsBottomSheet> {
  final _formKey = GlobalKey<FormState>();
  final _accountNumberController = TextEditingController();
  final _accountHolderController = TextEditingController();
  SupportedBankOption _selectedBank = kSupportedVietnameseBanks.first;
  String? _formError;
  int? _deletingAccountId;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(sellerHubViewModelProvider).loadBankAccounts();
    });
  }

  @override
  void dispose() {
    _accountNumberController.dispose();
    _accountHolderController.dispose();
    super.dispose();
  }

  Future<void> _submitNewAccount() async {
    setState(() => _formError = null);
    if (!(_formKey.currentState?.validate() ?? false)) return;

    final vm = ref.read(sellerHubViewModelProvider);
    try {
      await vm.addBankAccount(
        bankCode: _selectedBank.code,
        bankName: _selectedBank.name,
        accountNumber: _accountNumberController.text.trim(),
        accountHolder: _accountHolderController.text.trim(),
      );
      if (!mounted) return;
      _accountNumberController.clear();
      _accountHolderController.clear();
      FocusScope.of(context).unfocus();
      widget.onToast('Đã liên kết tài khoản ${_selectedBank.name} thành công.');
    } on ApiException catch (e) {
      if (mounted) setState(() => _formError = e.message);
    } catch (_) {
      if (mounted) {
        setState(
          () => _formError = 'Không thể lưu tài khoản ngân hàng. Vui lòng thử lại.',
        );
      }
    }
  }

  Future<void> _deleteAccount(SellerBankAccountModel account) async {
    if (_deletingAccountId != null) return;
    setState(() => _deletingAccountId = account.id);
    try {
      await ref
          .read(sellerHubViewModelProvider)
          .deleteBankAccount(account.id);
      if (!mounted) return;
      widget.onToast('Đã xóa tài khoản ${account.displayLabel}.');
    } on ApiException catch (e) {
      if (mounted) widget.onToast(e.message, isError: true);
    } catch (_) {
      if (mounted) {
        widget.onToast(
          'Không thể xóa tài khoản ngân hàng. Vui lòng thử lại.',
          isError: true,
        );
      }
    } finally {
      if (mounted) setState(() => _deletingAccountId = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerHubViewModelProvider);
    final accounts = vm.bankAccounts;
    final bottomInset = MediaQuery.of(context).viewInsets.bottom;

    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.88,
      ),
      decoration: const BoxDecoration(
        color: AppColors.canvasParchment,
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      child: Padding(
        padding: EdgeInsets.only(bottom: bottomInset),
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(18, 10, 18, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Drag Handle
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
              const SizedBox(height: 14),

              // Header
              Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: AppColors.pineDeep.withValues(alpha: 0.12),
                      shape: BoxShape.circle,
                    ),
                    child: const Icon(
                      Icons.account_balance_rounded,
                      color: AppColors.pineDeep,
                      size: 19,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Tài khoản ngân hàng',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 17,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.of(context).pop(),
                    icon: const Icon(Icons.close_rounded),
                    color: AppColors.textMuted,
                    visualDensity: VisualDensity.compact,
                  ),
                ],
              ),
              const SizedBox(height: 14),

              // Linked Accounts List
              Text(
                'Tài khoản đã liên kết (${accounts.length})',
                style: AppTypography.labelStrong.copyWith(
                  fontSize: 13,
                  color: AppColors.textCharcoal,
                ),
              ),
              const SizedBox(height: 8),

              if (vm.isLoadingBankAccounts && accounts.isEmpty)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 16),
                  child: Center(
                    child: CircularProgressIndicator(color: AppColors.pineDeep),
                  ),
                )
              else if (accounts.isEmpty)
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceCard,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(color: AppColors.borderWarm),
                  ),
                  child: Text(
                    'Chưa có tài khoản ngân hàng nào được liên kết. Thêm tài khoản bên dưới để nhận tiền rút.',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textMuted,
                      height: 1.4,
                    ),
                  ),
                )
              else
                Column(
                  children: accounts.map((acc) {
                    final isDeleting = _deletingAccountId == acc.id;
                    return Container(
                      margin: const EdgeInsets.only(bottom: 8),
                      padding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 10,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.surfaceCard,
                        borderRadius: DesignTokens.borderRadiusMd,
                        border: Border.all(
                          color: acc.isDefault
                              ? AppColors.pineDeep.withValues(alpha: 0.45)
                              : AppColors.borderWarm,
                        ),
                      ),
                      child: Row(
                        children: [
                          Container(
                            width: 36,
                            height: 36,
                            decoration: BoxDecoration(
                              color: AppColors.pineDeep.withValues(alpha: 0.10),
                              borderRadius: DesignTokens.borderRadiusSm,
                            ),
                            alignment: Alignment.center,
                            child: Text(
                              acc.bankCode.length > 4
                                  ? acc.bankCode.substring(0, 4)
                                  : acc.bankCode,
                              style: const TextStyle(
                                color: AppColors.pineDeep,
                                fontWeight: FontWeight.w800,
                                fontSize: 10.5,
                              ),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    Flexible(
                                      child: Text(
                                        acc.displayLabel,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style:
                                            AppTypography.labelStrong.copyWith(
                                          fontSize: 13.5,
                                          color: AppColors.textCharcoal,
                                        ),
                                      ),
                                    ),
                                    if (acc.isDefault) ...[
                                      const SizedBox(width: 6),
                                      Container(
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 6,
                                          vertical: 2,
                                        ),
                                        decoration: BoxDecoration(
                                          color: AppColors.verifiedLeafBg,
                                          borderRadius:
                                              DesignTokens.borderRadiusFull,
                                        ),
                                        child: Text(
                                          'Mặc định',
                                          style: AppTypography.caption.copyWith(
                                            color: AppColors.verifiedLeaf,
                                            fontWeight: FontWeight.w700,
                                            fontSize: 10,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ],
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  acc.accountHolder,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: AppTypography.caption.copyWith(
                                    color: AppColors.textMuted,
                                    fontSize: 11.5,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          if (isDeleting)
                            const SizedBox(
                              width: 22,
                              height: 22,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: AppColors.priceCrimson,
                              ),
                            )
                          else
                            IconButton(
                              tooltip: 'Xóa tài khoản',
                              onPressed: () => _deleteAccount(acc),
                              icon: const Icon(
                                Icons.delete_outline_rounded,
                                color: AppColors.priceCrimson,
                                size: 20,
                              ),
                              visualDensity: VisualDensity.compact,
                            ),
                        ],
                      ),
                    );
                  }).toList(),
                ),

              const SizedBox(height: 16),
              const Divider(height: 1, color: AppColors.borderWarm),
              const SizedBox(height: 16),

              // Add New Bank Account Form
              Text(
                'Thêm tài khoản ngân hàng mới',
                style: AppTypography.labelStrong.copyWith(
                  fontSize: 14,
                  color: AppColors.textCharcoal,
                ),
              ),
              const SizedBox(height: 12),

              Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    DropdownButtonFormField<SupportedBankOption>(
                      value: _selectedBank,
                      isExpanded: true,
                      decoration: _sheetInputDecoration(
                        label: 'Ngân hàng',
                        prefixIcon: Icons.account_balance_outlined,
                      ),
                      items: kSupportedVietnameseBanks
                          .map(
                            (bank) => DropdownMenuItem<SupportedBankOption>(
                              value: bank,
                              child: Text(
                                bank.displayLabel,
                                style: AppTypography.bodySmall.copyWith(
                                  color: AppColors.textCharcoal,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ),
                          )
                          .toList(),
                      onChanged: (val) {
                        if (val != null) {
                          setState(() => _selectedBank = val);
                        }
                      },
                    ),
                    const SizedBox(height: 12),

                    TextFormField(
                      controller: _accountNumberController,
                      keyboardType: TextInputType.number,
                      inputFormatters: [
                        FilteringTextInputFormatter.digitsOnly,
                        LengthLimitingTextInputFormatter(20),
                      ],
                      decoration: _sheetInputDecoration(
                        label: 'Số tài khoản',
                        hint: 'Nhập 6–20 chữ số',
                        prefixIcon: Icons.credit_card_outlined,
                      ),
                      validator: (value) {
                        final digits = (value ?? '').trim();
                        if (digits.isEmpty) {
                          return 'Vui lòng nhập số tài khoản.';
                        }
                        if (digits.length < 6 || digits.length > 20) {
                          return 'Số tài khoản phải từ 6 đến 20 chữ số.';
                        }
                        return null;
                      },
                    ),
                    const SizedBox(height: 12),

                    TextFormField(
                      controller: _accountHolderController,
                      textCapitalization: TextCapitalization.characters,
                      inputFormatters: [
                        _UpperCaseTextFormatter(),
                        LengthLimitingTextInputFormatter(120),
                      ],
                      decoration: _sheetInputDecoration(
                        label: 'Tên chủ tài khoản',
                        hint: 'VD: NGUYEN VAN A',
                        prefixIcon: Icons.person_outline_rounded,
                      ),
                      validator: (value) {
                        if ((value ?? '').trim().length < 2) {
                          return 'Vui lòng nhập tên chủ tài khoản.';
                        }
                        return null;
                      },
                    ),

                    if (_formError != null) ...[
                      const SizedBox(height: 10),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: AppColors.priceCrimsonSoft,
                          borderRadius: DesignTokens.borderRadiusSm,
                          border: Border.all(
                            color: AppColors.priceCrimson.withValues(alpha: 0.4),
                          ),
                        ),
                        child: Text(
                          _formError!,
                          style: AppTypography.caption.copyWith(
                            color: AppColors.priceCrimson,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],

                    const SizedBox(height: 16),

                    SizedBox(
                      width: double.infinity,
                      height: 48,
                      child: ElevatedButton.icon(
                        key: const Key('btn_save_bank_account'),
                        onPressed:
                            vm.isSavingBankAccount ? null : _submitNewAccount,
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.pineDeep,
                          foregroundColor: Colors.white,
                          disabledBackgroundColor:
                              AppColors.pineDeep.withValues(alpha: 0.55),
                          shape: RoundedRectangleBorder(
                            borderRadius: DesignTokens.borderRadiusMd,
                          ),
                          elevation: 0,
                        ),
                        icon: vm.isSavingBankAccount
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: Colors.white,
                                ),
                              )
                            : const Icon(Icons.check_circle_outline_rounded,
                                size: 19),
                        label: Text(
                          vm.isSavingBankAccount
                              ? 'Đang lưu...'
                              : 'Lưu tài khoản',
                          style: const TextStyle(
                            fontSize: 14.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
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
  }
}

// =============================================================================
// BOTTOM SHEET 2: RÚT TIỀN VỀ NGÂN HÀNG
// =============================================================================
class _WithdrawBottomSheet extends ConsumerStatefulWidget {
  final void Function(String message, {bool isError}) onToast;
  final VoidCallback onWithdrawSuccess;

  const _WithdrawBottomSheet({
    required this.onToast,
    required this.onWithdrawSuccess,
  });

  @override
  ConsumerState<_WithdrawBottomSheet> createState() =>
      _WithdrawBottomSheetState();
}

class _WithdrawBottomSheetState extends ConsumerState<_WithdrawBottomSheet> {
  final _amountController = TextEditingController();
  int? _selectedBankAccountId;
  String? _validationError;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final vm = ref.read(sellerHubViewModelProvider);
      if (vm.bankAccounts.isEmpty) {
        vm.loadBankAccounts();
      } else {
        setState(() {
          _selectedBankAccountId = vm.defaultBankAccount?.id;
        });
      }
    });
  }

  @override
  void dispose() {
    _amountController.dispose();
    super.dispose();
  }

  double _parseAmount() {
    final digitsOnly =
        _amountController.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (digitsOnly.isEmpty) return 0.0;
    return double.tryParse(digitsOnly) ?? 0.0;
  }

  void _fillMaxAmount(double availableBalance) {
    final maxAmount = availableBalance.floor();
    final formatted = _formatDigitsWithDots(maxAmount.toString());
    _amountController.value = TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: formatted.length),
    );
    setState(() {
      _validationError = _validateAmountValue(
        maxAmount.toDouble(),
        availableBalance,
      );
    });
  }

  String? _validateAmountValue(double amount, double availableBalance) {
    if (availableBalance <= 0) {
      return 'Số dư ví đang âm do cấn trừ khiếu nại. Doanh thu từ các đơn hàng tiếp theo sẽ tự động bù trừ khoản này.';
    }
    if (availableBalance < 10000) {
      return 'Số dư khả dụng hiện tại chưa đủ mức tối thiểu 10.000đ để rút.';
    }
    if (amount <= 0) {
      return 'Vui lòng nhập số tiền cần rút.';
    }
    if (amount < 10000) {
      return 'Số tiền rút tối thiểu là 10.000đ.';
    }
    if (amount > availableBalance) {
      return 'Số tiền rút không được vượt quá số dư khả dụng (${VndFormatter.format(availableBalance)}).';
    }
    return null;
  }

  Future<void> _confirmWithdraw(
    SellerHubViewModel vm,
    SellerBankAccountModel selectedAccount,
    double availableBalance,
  ) async {
    final amount = _parseAmount();
    final error = _validateAmountValue(amount, availableBalance);
    if (error != null) {
      setState(() => _validationError = error);
      return;
    }

    setState(() => _validationError = null);

    try {
      await vm.withdrawToBank(
        bankAccountId: selectedAccount.id,
        amount: amount,
      );
      if (!mounted) return;
      widget.onWithdrawSuccess();
      Navigator.of(context).pop(false);
      widget.onToast(
        'Rút ${VndFormatter.format(amount)} về ${selectedAccount.displayLabel} thành công.',
      );
    } on ApiException catch (e) {
      if (mounted) setState(() => _validationError = e.message);
    } catch (_) {
      if (mounted) {
        setState(
          () => _validationError =
              'Không thể thực hiện yêu cầu rút tiền. Vui lòng thử lại.',
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerHubViewModelProvider);
    final accounts = vm.bankAccounts;
    final availableBalance = vm.walletOverview?.walletBalance ?? 0.0;
    final bottomInset = MediaQuery.of(context).viewInsets.bottom;

    SellerBankAccountModel? resolvedAccount;
    if (accounts.isNotEmpty) {
      for (final acc in accounts) {
        if (acc.id == _selectedBankAccountId) {
          resolvedAccount = acc;
          break;
        }
      }
      resolvedAccount ??= vm.defaultBankAccount ?? accounts.first;
      _selectedBankAccountId = resolvedAccount.id;
    }

    final currentAmount = _parseAmount();
    final canSubmit = resolvedAccount != null &&
        !vm.isWithdrawing &&
        currentAmount >= 10000 &&
        currentAmount <= availableBalance;

    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.86,
      ),
      decoration: const BoxDecoration(
        color: AppColors.canvasParchment,
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      child: Padding(
        padding: EdgeInsets.only(bottom: bottomInset),
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(18, 10, 18, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Drag Handle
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
              const SizedBox(height: 14),

              // Header
              Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: const BoxDecoration(
                      color: AppColors.ctaTerracottaSoft,
                      shape: BoxShape.circle,
                    ),
                    child: const Icon(
                      Icons.outbox_rounded,
                      color: AppColors.ctaTerracotta,
                      size: 19,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Rút tiền về ngân hàng',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 17,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.of(context).pop(false),
                    icon: const Icon(Icons.close_rounded),
                    color: AppColors.textMuted,
                    visualDensity: VisualDensity.compact,
                  ),
                ],
              ),
              const SizedBox(height: 16),

              if (vm.isLoadingBankAccounts && accounts.isEmpty)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 28),
                  child: Center(
                    child: CircularProgressIndicator(color: AppColors.pineDeep),
                  ),
                )
              else if (accounts.isEmpty)
                // No Linked Bank Accounts State
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(18),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceCard,
                    borderRadius: DesignTokens.borderRadiusLg,
                    border: Border.all(color: AppColors.borderWarm),
                  ),
                  child: Column(
                    children: [
                      Container(
                        width: 52,
                        height: 52,
                        decoration: BoxDecoration(
                          color: AppColors.pineDeep.withValues(alpha: 0.10),
                          shape: BoxShape.circle,
                        ),
                        child: const Icon(
                          Icons.account_balance_outlined,
                          size: 26,
                          color: AppColors.pineDeep,
                        ),
                      ),
                      const SizedBox(height: 12),
                      Text(
                        'Chưa có tài khoản ngân hàng liên kết',
                        textAlign: TextAlign.center,
                        style: AppTypography.labelStrong.copyWith(
                          fontSize: 14.5,
                          color: AppColors.textCharcoal,
                        ),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        'Vui lòng liên kết ít nhất một tài khoản ngân hàng để thực hiện rút tiền từ ví bán hàng.',
                        textAlign: TextAlign.center,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                          height: 1.45,
                        ),
                      ),
                      const SizedBox(height: 16),
                      SizedBox(
                        width: double.infinity,
                        height: 46,
                        child: ElevatedButton.icon(
                          key: const Key('btn_link_bank_from_withdraw'),
                          onPressed: () => Navigator.of(context).pop(true),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: AppColors.pineDeep,
                            foregroundColor: Colors.white,
                            shape: RoundedRectangleBorder(
                              borderRadius: DesignTokens.borderRadiusMd,
                            ),
                            elevation: 0,
                          ),
                          icon: const Icon(Icons.add_card_rounded, size: 19),
                          label: const Text(
                            'Liên kết tài khoản ngân hàng',
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                )
              else ...[
                // Available Balance Display
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 12,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.verifiedLeafBg,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(
                      color: AppColors.verifiedLeaf.withValues(alpha: 0.35),
                    ),
                  ),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        'Số dư khả dụng hiện tại',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.pineDeep,
                          fontWeight: FontWeight.w600,
                          fontSize: 12.5,
                        ),
                      ),
                      Text(
                        VndFormatter.format(availableBalance),
                        style: AppTypography.labelStrong.copyWith(
                          color: AppColors.pineDeep,
                          fontSize: 16,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),

                // Select Destination Bank Account
                DropdownButtonFormField<int>(
                  value: resolvedAccount?.id,
                  isExpanded: true,
                  decoration: _sheetInputDecoration(
                    label: 'Tài khoản ngân hàng nhận tiền',
                    prefixIcon: Icons.account_balance_rounded,
                  ),
                  items: accounts
                      .map(
                        (acc) => DropdownMenuItem<int>(
                          value: acc.id,
                          child: Text(
                            '${acc.displayLabel} — ${acc.accountHolder}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.bodySmall.copyWith(
                              color: AppColors.textCharcoal,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      )
                      .toList(),
                  onChanged: (val) {
                    if (val != null) {
                      setState(() => _selectedBankAccountId = val);
                    }
                  },
                ),
                const SizedBox(height: 14),

                // Amount Input + Quick "Rút tối đa" button
                TextField(
                  key: const Key('input_withdraw_amount'),
                  controller: _amountController,
                  keyboardType: TextInputType.number,
                  inputFormatters: [
                    _ThousandsSeparatorInputFormatter(),
                  ],
                  onChanged: (_) {
                    final parsed = _parseAmount();
                    setState(() {
                      _validationError = parsed == 0
                          ? null
                          : _validateAmountValue(parsed, availableBalance);
                    });
                  },
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 18,
                    color: AppColors.textCharcoal,
                    fontWeight: FontWeight.w800,
                  ),
                  decoration: _sheetInputDecoration(
                    label: 'Số tiền muốn rút',
                    hint: 'Tối thiểu 10.000',
                    prefixIcon: Icons.payments_outlined,
                  ).copyWith(
                    suffixText: 'đ ',
                    suffixStyle: AppTypography.labelStrong.copyWith(
                      color: AppColors.textCharcoal,
                      fontSize: 15,
                    ),
                    suffixIcon: Padding(
                      padding: const EdgeInsets.only(right: 6),
                      child: TextButton(
                        key: const Key('btn_withdraw_max'),
                        onPressed: availableBalance > 0
                            ? () => _fillMaxAmount(availableBalance)
                            : null,
                        style: TextButton.styleFrom(
                          foregroundColor: AppColors.ctaTerracotta,
                          padding: const EdgeInsets.symmetric(
                            horizontal: 10,
                            vertical: 4,
                          ),
                          minimumSize: Size.zero,
                          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        ),
                        child: const Text(
                          'Rút tối đa',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                    ),
                  ),
                ),

                if (_validationError != null) ...[
                  const SizedBox(height: 8),
                  Text(
                    _validationError!,
                    style: AppTypography.caption.copyWith(
                      color: AppColors.priceCrimson,
                      fontWeight: FontWeight.w600,
                      fontSize: 12,
                    ),
                  ),
                ] else ...[
                  const SizedBox(height: 6),
                  Text(
                    'Hạn mức mỗi lần rút: từ 10.000đ đến ${VndFormatter.format(availableBalance)}.',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textMuted,
                      fontSize: 11.5,
                    ),
                  ),
                ],

                const SizedBox(height: 12),

                // Simulation Notice
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 11,
                    vertical: 9,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.creamBadgeSoft,
                    borderRadius: DesignTokens.borderRadiusSm,
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: Row(
                    children: [
                      const Icon(
                        Icons.info_outline_rounded,
                        size: 16,
                        color: AppColors.primaryVintageBrown,
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Mô phỏng giải ngân — không phát sinh giao dịch ngân hàng thật.',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.primaryVintageBrown,
                            fontWeight: FontWeight.w600,
                            fontSize: 11.5,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),

                const SizedBox(height: 18),

                // Confirm Withdraw Button (with loading state & anti-double-tap)
                SizedBox(
                  width: double.infinity,
                  height: 48,
                  child: ElevatedButton.icon(
                    key: const Key('btn_confirm_withdraw'),
                    onPressed: canSubmit
                        ? () => _confirmWithdraw(
                              vm,
                              resolvedAccount!,
                              availableBalance,
                            )
                        : null,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.ctaTerracotta,
                      foregroundColor: Colors.white,
                      disabledBackgroundColor:
                          AppColors.ctaTerracotta.withValues(alpha: 0.42),
                      disabledForegroundColor:
                          Colors.white.withValues(alpha: 0.85),
                      shape: RoundedRectangleBorder(
                        borderRadius: DesignTokens.borderRadiusMd,
                      ),
                      elevation: 0,
                    ),
                    icon: vm.isWithdrawing
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(
                              strokeWidth: 2,
                              color: Colors.white,
                            ),
                          )
                        : const Icon(Icons.check_rounded, size: 20),
                    label: Text(
                      vm.isWithdrawing
                          ? 'Đang xử lý rút tiền...'
                          : 'Xác nhận rút tiền',
                      style: const TextStyle(
                        fontSize: 14.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

// =============================================================================
// SHARED INPUT DECORATION & FORMATTERS
// =============================================================================
InputDecoration _sheetInputDecoration({
  required String label,
  String? hint,
  required IconData prefixIcon,
}) {
  return InputDecoration(
    labelText: label,
    hintText: hint,
    filled: true,
    fillColor: AppColors.surfaceCard,
    prefixIcon: Icon(prefixIcon, size: 19, color: AppColors.pineDeep),
    labelStyle: AppTypography.caption.copyWith(
      color: AppColors.textMuted,
      fontWeight: FontWeight.w600,
      fontSize: 12.5,
    ),
    hintStyle: AppTypography.caption.copyWith(
      color: AppColors.textMuted.withValues(alpha: 0.75),
      fontSize: 12.5,
    ),
    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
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
      borderSide: const BorderSide(color: AppColors.pineDeep, width: 1.5),
    ),
    errorBorder: OutlineInputBorder(
      borderRadius: DesignTokens.borderRadiusMd,
      borderSide: const BorderSide(color: AppColors.priceCrimson),
    ),
  );
}

String _formatDigitsWithDots(String digits) {
  final clean = digits.replaceAll(RegExp(r'^0+(?=\d)'), '');
  if (clean.isEmpty) return '';
  final buffer = StringBuffer();
  final len = clean.length;
  for (int i = 0; i < len; i++) {
    if (i > 0 && (len - i) % 3 == 0) {
      buffer.write('.');
    }
    buffer.write(clean[i]);
  }
  return buffer.toString();
}

class _UpperCaseTextFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    return newValue.copyWith(text: newValue.text.toUpperCase());
  }
}

class _ThousandsSeparatorInputFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final digitsOnly = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (digitsOnly.isEmpty) {
      return const TextEditingValue(
        text: '',
        selection: TextSelection.collapsed(offset: 0),
      );
    }
    final capped =
        digitsOnly.length > 12 ? digitsOnly.substring(0, 12) : digitsOnly;
    final formatted = _formatDigitsWithDots(capped);
    return TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: formatted.length),
    );
  }
}
