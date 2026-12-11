import '../../../core/utils/safe_json_parser.dart';
import 'wallet_transaction_model.dart';

/// Overview model for Seller Wallet and Escrow reconciliation (M-SL-08).
class SellerWalletOverviewModel {
  final double walletBalance;
  final double escrowHeldBalance;
  final double totalEarned;
  final double totalSales;
  final double withdrawnTotal;
  final int completedOrdersCount;
  final List<WalletTransactionModel> transactions;

  const SellerWalletOverviewModel({
    required this.walletBalance,
    required this.escrowHeldBalance,
    this.totalEarned = 0.0,
    this.totalSales = 0.0,
    this.withdrawnTotal = 0.0,
    this.completedOrdersCount = 0,
    this.transactions = const [],
  });

  SellerWalletOverviewModel copyWith({
    double? walletBalance,
    double? escrowHeldBalance,
    double? totalEarned,
    double? totalSales,
    double? withdrawnTotal,
    int? completedOrdersCount,
    List<WalletTransactionModel>? transactions,
  }) {
    return SellerWalletOverviewModel(
      walletBalance: walletBalance ?? this.walletBalance,
      escrowHeldBalance: escrowHeldBalance ?? this.escrowHeldBalance,
      totalEarned: totalEarned ?? this.totalEarned,
      totalSales: totalSales ?? this.totalSales,
      withdrawnTotal: withdrawnTotal ?? this.withdrawnTotal,
      completedOrdersCount: completedOrdersCount ?? this.completedOrdersCount,
      transactions: transactions ?? this.transactions,
    );
  }

  factory SellerWalletOverviewModel.fromJson(Map<String, dynamic> json) {
    final List<WalletTransactionModel> txList = [];
    final rawList = json['wallet_transactions'] ?? json['transactions'];
    if (rawList is List) {
      for (final tx in rawList) {
        if (tx is Map<String, dynamic>) {
          txList.add(WalletTransactionModel.fromJson(tx));
        } else if (tx is Map) {
          txList.add(
            WalletTransactionModel.fromJson(Map<String, dynamic>.from(tx)),
          );
        }
      }
    }

    final double balance = SafeJsonParser.toDouble(
      json['available_balance'] ?? json['wallet_balance'],
    );
    final double escrow = SafeJsonParser.toDouble(
      json['pending_balance'] ??
          json['escrow_holding'] ??
          json['escrow_held_balance'],
    );
    final double earned = SafeJsonParser.toDouble(
      json['total_earned'],
      defaultValue: balance + escrow,
    );
    final double sales = SafeJsonParser.toDouble(
      json['total_sales'] ?? json['revenue'] ?? json['total_revenue'],
      defaultValue: earned,
    );
    final double withdrawn = SafeJsonParser.toDouble(json['withdrawn_total']);

    return SellerWalletOverviewModel(
      walletBalance: balance,
      escrowHeldBalance: escrow,
      totalEarned: earned,
      totalSales: sales,
      withdrawnTotal: withdrawn,
      completedOrdersCount: SafeJsonParser.toInt(json['completed_orders_count']),
      transactions: txList,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'wallet_balance': walletBalance,
      'available_balance': walletBalance,
      'escrow_held_balance': escrowHeldBalance,
      'total_earned': totalEarned,
      'total_sales': totalSales,
      'withdrawn_total': withdrawnTotal,
      'completed_orders_count': completedOrdersCount,
      'wallet_transactions': transactions.map((t) => t.toJson()).toList(),
    };
  }
}
