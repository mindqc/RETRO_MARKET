import 'package:flutter/material.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../models/product_filter_query.dart';
import '../models/taxonomy_model.dart';

/// M-DS-03: Multi-Filter Bottom Sheet
class ProductFilterBottomSheet extends StatefulWidget {
  final ProductFilterQuery initialQuery;
  final TaxonomyModel? taxonomy;
  final ValueChanged<ProductFilterQuery> onApply;
  final String title;

  const ProductFilterBottomSheet({
    super.key,
    required this.initialQuery,
    this.taxonomy,
    required this.onApply,
    this.title = 'Bộ lọc sản phẩm',
  });

  static Future<void> show(
    BuildContext context, {
    required ProductFilterQuery initialQuery,
    TaxonomyModel? taxonomy,
    required ValueChanged<ProductFilterQuery> onApply,
    String title = 'Bộ lọc sản phẩm',
  }) {
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(
          top: Radius.circular(DesignTokens.radius2xl),
        ),
      ),
      builder: (ctx) => ProductFilterBottomSheet(
        initialQuery: initialQuery,
        taxonomy: taxonomy,
        onApply: onApply,
        title: title,
      ),
    );
  }

  @override
  State<ProductFilterBottomSheet> createState() =>
      _ProductFilterBottomSheetState();
}

class _ProductFilterBottomSheetState extends State<ProductFilterBottomSheet> {
  late String? _listingType;
  late String? _condition;
  late int? _categoryId;
  late int? _brandId;
  late String? _sort;

  late TextEditingController _minPriceController;
  late TextEditingController _maxPriceController;

  String? _priceErrorMessage;

  @override
  void initState() {
    super.initState();
    _listingType = widget.initialQuery.listingType;
    _condition = widget.initialQuery.condition;
    _categoryId = widget.initialQuery.categoryId;
    _brandId = widget.initialQuery.brandId;
    _sort = widget.initialQuery.sort ?? 'newest';

    _minPriceController = TextEditingController(
      text: widget.initialQuery.minPrice != null
          ? widget.initialQuery.minPrice!.toInt().toString()
          : '',
    );
    _maxPriceController = TextEditingController(
      text: widget.initialQuery.maxPrice != null
          ? widget.initialQuery.maxPrice!.toInt().toString()
          : '',
    );

    _minPriceController.addListener(_validatePrices);
    _maxPriceController.addListener(_validatePrices);
    _validatePrices();
  }

  @override
  void dispose() {
    _minPriceController.removeListener(_validatePrices);
    _maxPriceController.removeListener(_validatePrices);
    _minPriceController.dispose();
    _maxPriceController.dispose();
    super.dispose();
  }

  double? _parsePriceInput(String raw) {
    final cleaned = raw.trim().replaceAll(RegExp(r'[\.,\s]'), '');
    if (cleaned.isEmpty) return null;
    return double.tryParse(cleaned);
  }

  void _validatePrices() {
    final min = _parsePriceInput(_minPriceController.text);
    final max = _parsePriceInput(_maxPriceController.text);

    if (min != null && max != null && min > max) {
      if (_priceErrorMessage != 'Giá tối thiểu không được lớn hơn giá tối đa') {
        setState(() {
          _priceErrorMessage = 'Giá tối thiểu không được lớn hơn giá tối đa';
        });
      }
    } else {
      if (_priceErrorMessage != null) {
        setState(() {
          _priceErrorMessage = null;
        });
      }
    }
  }

  bool get _isPriceValid => _priceErrorMessage == null;

  void _resetAll() {
    setState(() {
      _listingType = null;
      _condition = null;
      _categoryId = null;
      _brandId = null;
      _sort = 'newest';
      _minPriceController.clear();
      _maxPriceController.clear();
      _priceErrorMessage = null;
    });
  }

  void _applyFilters() {
    if (!_isPriceValid) return;

    final min = _parsePriceInput(_minPriceController.text);
    final max = _parsePriceInput(_maxPriceController.text);

    final updatedQuery = ProductFilterQuery(
      q: widget.initialQuery.q,
      categoryId: _categoryId,
      brandId: _brandId,
      listingType: _listingType,
      condition: _condition,
      verificationLevel: widget.initialQuery.verificationLevel,
      minPrice: min,
      maxPrice: max,
      sort: _sort ?? 'newest',
      page: 1,
      perPage: widget.initialQuery.perPage,
    );

    Navigator.of(context).pop();
    widget.onApply(updatedQuery);
  }

  @override
  Widget build(BuildContext context) {
    final bottomInset = MediaQuery.of(context).viewInsets.bottom;

    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.85,
      ),
      padding: EdgeInsets.only(bottom: bottomInset),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Center(
            child: Container(
              margin: const EdgeInsets.only(top: 12, bottom: 8),
              width: 40,
              height: 4,
              decoration: BoxDecoration(
                color: AppColors.borderWarm,
                borderRadius: DesignTokens.borderRadiusFull,
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  widget.title,
                  style: AppTypography.headingMedium.copyWith(fontSize: 19),
                ),
                TextButton(
                  onPressed: _resetAll,
                  child: const Text(
                    'Thiết lập lại',
                    style: TextStyle(
                      color: AppColors.ctaTerracotta,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ],
            ),
          ),
          const Divider(height: 1, color: AppColors.borderWarm),

          Flexible(
            child: ListView(
              padding: const EdgeInsets.all(20),
              children: [
                _buildSectionTitle('Khoảng giá (VNĐ)'),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _minPriceController,
                        keyboardType: TextInputType.number,
                        decoration: InputDecoration(
                          hintText: 'Từ 0đ',
                          filled: true,
                          fillColor: AppColors.surfaceSection,
                          contentPadding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 12,
                          ),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(14),
                            borderSide: const BorderSide(
                              color: AppColors.borderWarm,
                            ),
                          ),
                        ),
                      ),
                    ),
                    const Padding(
                      padding: EdgeInsets.symmetric(horizontal: 10),
                      child: Text(
                        '—',
                        style: TextStyle(color: AppColors.textMuted),
                      ),
                    ),
                    Expanded(
                      child: TextField(
                        controller: _maxPriceController,
                        keyboardType: TextInputType.number,
                        decoration: InputDecoration(
                          hintText: 'Đến ... đ',
                          filled: true,
                          fillColor: AppColors.surfaceSection,
                          contentPadding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 12,
                          ),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(14),
                            borderSide: const BorderSide(
                              color: AppColors.borderWarm,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
                if (_priceErrorMessage != null) ...[
                  const SizedBox(height: 6),
                  Text(
                    _priceErrorMessage!,
                    style: const TextStyle(
                      color: AppColors.priceCrimson,
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
                const SizedBox(height: 20),

                _buildSectionTitle('Hình thức bán'),
                const SizedBox(height: 10),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _buildChoiceChip(
                      label: 'Tất cả',
                      isSelected: _listingType == null,
                      onSelected: () => setState(() => _listingType = null),
                    ),
                    _buildChoiceChip(
                      label: 'Mua ngay (Giá cố định)',
                      isSelected: _listingType == 'FIXED_PRICE',
                      onSelected: () =>
                          setState(() => _listingType = 'FIXED_PRICE'),
                    ),
                    _buildChoiceChip(
                      label: 'Đấu giá (Sàn Live)',
                      isSelected: _listingType == 'AUCTION',
                      onSelected: () =>
                          setState(() => _listingType = 'AUCTION'),
                    ),
                  ],
                ),
                const SizedBox(height: 20),

                _buildSectionTitle('Tình trạng sản phẩm'),
                const SizedBox(height: 10),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _buildChoiceChip(
                      label: 'Tất cả',
                      isSelected: _condition == null,
                      onSelected: () => setState(() => _condition = null),
                    ),
                    _buildChoiceChip(
                      label: 'Mới nguyên tag (100%)',
                      isSelected: _condition == 'NEW_WITH_TAGS',
                      onSelected: () =>
                          setState(() => _condition = 'NEW_WITH_TAGS'),
                    ),
                    _buildChoiceChip(
                      label: 'Như mới (95%+)',
                      isSelected: _condition == 'LIKE_NEW',
                      onSelected: () => setState(() => _condition = 'LIKE_NEW'),
                    ),
                    _buildChoiceChip(
                      label: 'Tốt (85%-90%)',
                      isSelected: _condition == 'GOOD',
                      onSelected: () => setState(() => _condition = 'GOOD'),
                    ),
                    _buildChoiceChip(
                      label: 'Chấp nhận được (70%-80%)',
                      isSelected: _condition == 'FAIR',
                      onSelected: () => setState(() => _condition = 'FAIR'),
                    ),
                    _buildChoiceChip(
                      label: 'Vintage Worn (Cũ bạc đẹp)',
                      isSelected: _condition == 'VINTAGE_WORN',
                      onSelected: () =>
                          setState(() => _condition = 'VINTAGE_WORN'),
                    ),
                  ],
                ),
                const SizedBox(height: 20),

                _buildSectionTitle('Sắp xếp theo'),
                const SizedBox(height: 10),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _buildChoiceChip(
                      label: 'Mới nhất',
                      isSelected: _sort == 'newest',
                      onSelected: () => setState(() => _sort = 'newest'),
                    ),
                    _buildChoiceChip(
                      label: 'Giá tăng dần',
                      isSelected: _sort == 'price_asc',
                      onSelected: () => setState(() => _sort = 'price_asc'),
                    ),
                    _buildChoiceChip(
                      label: 'Giá giảm dần',
                      isSelected: _sort == 'price_desc',
                      onSelected: () => setState(() => _sort = 'price_desc'),
                    ),
                    _buildChoiceChip(
                      label: 'Phổ biến nhất',
                      isSelected: _sort == 'popular',
                      onSelected: () => setState(() => _sort = 'popular'),
                    ),
                  ],
                ),
              ],
            ),
          ),

          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
              child: SizedBox(
                width: double.infinity,
                height: 50,
                child: ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.ctaTerracotta,
                    foregroundColor: Colors.white,
                    disabledBackgroundColor: AppColors.borderWarm,
                    shape: const StadiumBorder(),
                  ),
                  onPressed: _isPriceValid ? _applyFilters : null,
                  child: const Text(
                    'Áp dụng bộ lọc',
                    style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSectionTitle(String title) {
    return Text(
      title,
      style: AppTypography.headingSmall.copyWith(fontSize: 15),
    );
  }

  Widget _buildChoiceChip({
    required String label,
    required bool isSelected,
    required VoidCallback onSelected,
  }) {
    return ChoiceChip(
      label: Text(label),
      selected: isSelected,
      onSelected: (_) => onSelected(),
      backgroundColor: AppColors.surfaceSection,
      selectedColor: AppColors.creamBadgeBg,
      shape: const StadiumBorder(),
      labelStyle: TextStyle(
        color: isSelected ? AppColors.creamBadgeText : AppColors.textCharcoal,
        fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
        fontSize: 12.5,
      ),
      side: BorderSide(
        color: isSelected ? AppColors.creamBadgeBorder : AppColors.borderWarm,
      ),
    );
  }
}
