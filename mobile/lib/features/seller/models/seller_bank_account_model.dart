import '../../../core/utils/safe_json_parser.dart';

/// Popular Vietnamese bank option for linking seller payout accounts.
class SupportedBankOption {
  final String code;
  final String name;
  final String displayLabel;

  const SupportedBankOption({
    required this.code,
    required this.name,
    required this.displayLabel,
  });
}

const List<SupportedBankOption> kSupportedVietnameseBanks = [
  SupportedBankOption(
    code: 'VCB',
    name: 'Vietcombank',
    displayLabel: 'Vietcombank (VCB)',
  ),
  SupportedBankOption(
    code: 'TCB',
    name: 'Techcombank',
    displayLabel: 'Techcombank (TCB)',
  ),
  SupportedBankOption(
    code: 'MB',
    name: 'MB Bank',
    displayLabel: 'MB Bank (MB)',
  ),
  SupportedBankOption(
    code: 'BIDV',
    name: 'BIDV',
    displayLabel: 'BIDV',
  ),
  SupportedBankOption(
    code: 'VTB',
    name: 'VietinBank',
    displayLabel: 'VietinBank',
  ),
  SupportedBankOption(
    code: 'ACB',
    name: 'ACB',
    displayLabel: 'ACB',
  ),
  SupportedBankOption(
    code: 'TPB',
    name: 'TPBank',
    displayLabel: 'TPBank',
  ),
  SupportedBankOption(
    code: 'VPB',
    name: 'VPBank',
    displayLabel: 'VPBank',
  ),
];

/// Linked bank account belonging to a seller for wallet withdrawals.
class SellerBankAccountModel {
  final int id;
  final int userId;
  final String bankCode;
  final String bankName;
  final String accountNumber;
  final String maskedAccountNumber;
  final String last4;
  final String accountHolder;
  final bool isDefault;
  final DateTime? createdAt;

  const SellerBankAccountModel({
    required this.id,
    this.userId = 0,
    required this.bankCode,
    required this.bankName,
    this.accountNumber = '',
    required this.maskedAccountNumber,
    required this.last4,
    required this.accountHolder,
    this.isDefault = false,
    this.createdAt,
  });

  /// Compact badge label e.g. "VCB •••• 6789"
  String get shortLabel => '$bankCode $maskedAccountNumber';

  /// Full display label e.g. "Vietcombank •••• 6789"
  String get displayLabel => '$bankName $maskedAccountNumber';

  factory SellerBankAccountModel.fromJson(Map<String, dynamic> json) {
    final rawNumber = SafeJsonParser.toStringValue(json['account_number']);
    final digitsOnly = rawNumber.replaceAll(RegExp(r'\D'), '');
    final fallbackLast4 = digitsOnly.length <= 4
        ? digitsOnly
        : digitsOnly.substring(digitsOnly.length - 4);
    final resolvedLast4 = SafeJsonParser.toStringValue(
      json['last4'],
      defaultValue: fallbackLast4,
    );
    final resolvedMasked = SafeJsonParser.toStringValue(
      json['masked_account_number'],
      defaultValue: resolvedLast4.isNotEmpty ? '•••• $resolvedLast4' : '••••',
    );

    return SellerBankAccountModel(
      id: SafeJsonParser.toInt(json['id']),
      userId: SafeJsonParser.toInt(json['user_id']),
      bankCode: SafeJsonParser.toStringValue(json['bank_code']).toUpperCase(),
      bankName: SafeJsonParser.toStringValue(json['bank_name']),
      accountNumber: rawNumber,
      maskedAccountNumber: resolvedMasked,
      last4: resolvedLast4,
      accountHolder: SafeJsonParser.toStringValue(json['account_holder']),
      isDefault: SafeJsonParser.toBool(json['is_default']),
      createdAt: SafeJsonParser.toNullableDateTime(json['created_at']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'user_id': userId,
      'bank_code': bankCode,
      'bank_name': bankName,
      'account_number': accountNumber,
      'masked_account_number': maskedAccountNumber,
      'last4': last4,
      'account_holder': accountHolder,
      'is_default': isDefault,
      'created_at': createdAt?.toIso8601String(),
    };
  }
}
