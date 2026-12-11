import '../../../core/utils/safe_json_parser.dart';

/// Append-only immutable financial ledger entry in seller wallet (M-SL-08).
class WalletTransactionModel {
  final int id;
  final String transactionCode;
  final String type; // CREDIT, WITHDRAWAL, or DEBIT
  final String status; // COMPLETED, PENDING, FAILED
  final double amount;
  final double balanceBefore;
  final double balanceAfter;
  final String? referenceType;
  final String? referenceCode;
  final int? orderId;
  final int? bankAccountId;
  final String? description;
  final DateTime? createdAt;

  const WalletTransactionModel({
    required this.id,
    required this.transactionCode,
    required this.type,
    this.status = 'COMPLETED',
    required this.amount,
    this.balanceBefore = 0.0,
    required this.balanceAfter,
    this.referenceType,
    this.referenceCode,
    this.orderId,
    this.bankAccountId,
    this.description,
    this.createdAt,
  });

  bool get isCredit => type == 'CREDIT';
  bool get isWithdrawal => type == 'WITHDRAWAL';
  bool get isDisputeClawback =>
      type == 'DISPUTE_CLAWBACK' || type == 'REFUND_DEDUCTION';
  String get walletTxCode => transactionCode;
  double get displayAmount => amount.abs();

  String get titleLabel {
    if (isCredit) return 'Cộng tiền vào ví';
    if (isWithdrawal) return 'Rút tiền về ngân hàng';
    if (isDisputeClawback) return 'Khấu trừ hoàn tiền khiếu nại';
    return 'Trừ tiền ví';
  }

  String get statusLabel {
    switch (status.toUpperCase()) {
      case 'PENDING':
        return 'Đang xử lý';
      case 'FAILED':
        return 'Thất bại';
      default:
        return 'Thành công';
    }
  }

  factory WalletTransactionModel.fromJson(Map<String, dynamic> json) {
    String entryType = SafeJsonParser.toStringValue(
      json['entry_type'] ?? json['type'],
      defaultValue: 'CREDIT',
    ).toUpperCase();

    if (entryType.contains('CLAWBACK') ||
        entryType.contains('REFUND_DEDUCTION') ||
        entryType.contains('DISPUTE')) {
      entryType = 'DISPUTE_CLAWBACK';
    } else if (entryType.contains('WITHDRAW')) {
      entryType = 'WITHDRAWAL';
    } else if (entryType.contains('CREDIT') ||
        entryType.contains('RELEASE') ||
        entryType.contains('PAYOUT')) {
      entryType = 'CREDIT';
    } else if (entryType.contains('DEBIT') || entryType.contains('FEE')) {
      entryType = 'DEBIT';
    }

    final rawAmount = SafeJsonParser.toDouble(
      json['absolute_amount'] ?? json['amount'],
    );
    final normalizedAmount = rawAmount.abs();

    final status = SafeJsonParser.toStringValue(
      json['status'],
      defaultValue: 'COMPLETED',
    ).toUpperCase();

    String? refCode = SafeJsonParser.toNullableString(json['reference_code']);
    if (refCode == null && json['order'] is Map<String, dynamic>) {
      final o = json['order'] as Map<String, dynamic>;
      refCode = SafeJsonParser.toNullableString(o['order_code']);
    }

    return WalletTransactionModel(
      id: SafeJsonParser.toInt(json['id']),
      transactionCode: SafeJsonParser.toStringValue(
        json['transaction_code'] ?? json['wallet_tx_code'] ?? 'WTX-${json['id']}',
      ),
      type: entryType,
      status: status,
      amount: normalizedAmount,
      balanceBefore: SafeJsonParser.toDouble(json['balance_before']),
      balanceAfter: SafeJsonParser.toDouble(json['balance_after']),
      referenceType: SafeJsonParser.toNullableString(json['reference_type']),
      referenceCode: refCode,
      orderId: SafeJsonParser.toNullableInt(json['order_id']),
      bankAccountId: SafeJsonParser.toNullableInt(json['bank_account_id']),
      description: SafeJsonParser.toNullableString(json['description']),
      createdAt: SafeJsonParser.toNullableDateTime(json['created_at']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'transaction_code': transactionCode,
      'type': type,
      'entry_type': type,
      'status': status,
      'amount': isCredit ? displayAmount : -displayAmount,
      'absolute_amount': displayAmount,
      'balance_before': balanceBefore,
      'balance_after': balanceAfter,
      'reference_type': referenceType,
      'reference_code': referenceCode,
      'order_id': orderId,
      'bank_account_id': bankAccountId,
      'description': description,
      'created_at': createdAt?.toIso8601String(),
    };
  }
}
