import '../../../core/utils/safe_json_parser.dart';

/// Single time-bucket bar data point for the seller revenue & withdrawal chart.
class SellerWalletChartPoint {
  final String label;
  final double revenue;
  final double withdrawn;

  const SellerWalletChartPoint({
    required this.label,
    this.revenue = 0.0,
    this.withdrawn = 0.0,
  });

  factory SellerWalletChartPoint.fromJson(Map<String, dynamic> json) {
    return SellerWalletChartPoint(
      label: SafeJsonParser.toStringValue(json['label']),
      revenue: SafeJsonParser.toDouble(json['revenue']),
      withdrawn: SafeJsonParser.toDouble(json['withdrawn']),
    );
  }
}

/// Seller revenue, completed orders, withdrawn total, and chart series for a period.
class SellerWalletStatsModel {
  final String period; // month | quarter | year
  final String periodLabel;
  final double salesRevenue;
  final int completedOrdersCount;
  final double withdrawnTotal;
  final List<SellerWalletChartPoint> chartSeries;

  const SellerWalletStatsModel({
    this.period = 'month',
    this.periodLabel = '',
    this.salesRevenue = 0.0,
    this.completedOrdersCount = 0,
    this.withdrawnTotal = 0.0,
    this.chartSeries = const [],
  });

  factory SellerWalletStatsModel.fromJson(Map<String, dynamic> json) {
    final List<SellerWalletChartPoint> points = [];
    final rawSeries = json['chart_series'];
    if (rawSeries is List) {
      for (final item in rawSeries) {
        if (item is Map<String, dynamic>) {
          points.add(SellerWalletChartPoint.fromJson(item));
        } else if (item is Map) {
          points.add(
            SellerWalletChartPoint.fromJson(Map<String, dynamic>.from(item)),
          );
        }
      }
    }

    return SellerWalletStatsModel(
      period: SafeJsonParser.toStringValue(
        json['period'],
        defaultValue: 'month',
      ),
      periodLabel: SafeJsonParser.toStringValue(json['period_label']),
      salesRevenue: SafeJsonParser.toDouble(json['sales_revenue']),
      completedOrdersCount:
          SafeJsonParser.toInt(json['completed_orders_count']),
      withdrawnTotal: SafeJsonParser.toDouble(json['withdrawn_total']),
      chartSeries: points,
    );
  }
}
