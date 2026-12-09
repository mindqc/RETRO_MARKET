import 'package:flutter/material.dart';

import '../services/vn_location_service.dart';
import '../theme/app_colors.dart';
import '../theme/app_typography.dart';

/// Mở Modal Bottom Sheet chọn Tỉnh/Thành phố hoặc Phường/Xã có ô tìm kiếm
/// (hỗ trợ gõ tiếng Việt có dấu hoặc không dấu, không phân biệt hoa/thường).
Future<T?> showVnLocationPickerSheet<T>({
  required BuildContext context,
  required String title,
  required String searchHint,
  required List<T> items,
  required String Function(T item) labelBuilder,
  required String Function(T item) searchKeyBuilder,
  T? selectedItem,
  bool Function(T a, T b)? equals,
  String? subtitle,
}) {
  return showModalBottomSheet<T>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    backgroundColor: Colors.transparent,
    builder: (sheetContext) => _VnLocationPickerSheet<T>(
      title: title,
      subtitle: subtitle,
      searchHint: searchHint,
      items: items,
      labelBuilder: labelBuilder,
      searchKeyBuilder: searchKeyBuilder,
      selectedItem: selectedItem,
      equals: equals,
    ),
  );
}

class _VnLocationPickerSheet<T> extends StatefulWidget {
  final String title;
  final String? subtitle;
  final String searchHint;
  final List<T> items;
  final String Function(T item) labelBuilder;
  final String Function(T item) searchKeyBuilder;
  final T? selectedItem;
  final bool Function(T a, T b)? equals;

  const _VnLocationPickerSheet({
    required this.title,
    required this.searchHint,
    required this.items,
    required this.labelBuilder,
    required this.searchKeyBuilder,
    this.subtitle,
    this.selectedItem,
    this.equals,
  });

  @override
  State<_VnLocationPickerSheet<T>> createState() =>
      _VnLocationPickerSheetState<T>();
}

class _VnLocationPickerSheetState<T> extends State<_VnLocationPickerSheet<T>> {
  final TextEditingController _searchController = TextEditingController();
  late List<T> _filteredItems;
  String _query = '';

  @override
  void initState() {
    super.initState();
    _filteredItems = widget.items;
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  void _onSearchChanged(String rawValue) {
    final normalized = VnLocationService.normalizeVietnamese(rawValue);
    setState(() {
      _query = rawValue;
      if (normalized.isEmpty) {
        _filteredItems = widget.items;
      } else {
        _filteredItems = widget.items
            .where(
              (item) => VnLocationService.matchesNormalizedQuery(
                widget.searchKeyBuilder(item),
                normalized,
              ),
            )
            .toList(growable: false);
      }
    });
  }

  bool _isItemSelected(T item) {
    final selected = widget.selectedItem;
    if (selected == null) return false;
    if (widget.equals != null) return widget.equals!(item, selected);
    return item == selected;
  }

  @override
  Widget build(BuildContext context) {
    final mediaQuery = MediaQuery.of(context);
    final bottomInset = mediaQuery.viewInsets.bottom;
    final maxHeight = mediaQuery.size.height * 0.82;

    return Padding(
      padding: EdgeInsets.only(bottom: bottomInset),
      child: Container(
        constraints: BoxConstraints(maxHeight: maxHeight),
        decoration: const BoxDecoration(
          color: AppColors.surfaceCard,
          borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const SizedBox(height: 10),
            Container(
              width: 40,
              height: 4,
              decoration: BoxDecoration(
                color: AppColors.borderWarm,
                borderRadius: BorderRadius.circular(999),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 8, 8),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          widget.title,
                          style: AppTypography.headingSmall.copyWith(
                            fontSize: 16.5,
                            color: AppColors.textCharcoal,
                          ),
                        ),
                        if (widget.subtitle != null &&
                            widget.subtitle!.trim().isNotEmpty) ...[
                          const SizedBox(height: 2),
                          Text(
                            widget.subtitle!,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                  Text(
                    '${_filteredItems.length}',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textMuted,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(width: 4),
                  IconButton(
                    tooltip: 'Đóng',
                    onPressed: () => Navigator.of(context).pop(),
                    icon: const Icon(
                      Icons.close_rounded,
                      color: AppColors.textMuted,
                    ),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
              child: TextField(
                controller: _searchController,
                onChanged: _onSearchChanged,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  hintText: widget.searchHint,
                  hintStyle: const TextStyle(
                    fontSize: 14,
                    color: AppColors.textMuted,
                  ),
                  prefixIcon: const Icon(
                    Icons.search_rounded,
                    size: 20,
                    color: AppColors.textMuted,
                  ),
                  suffixIcon: _query.isNotEmpty
                      ? IconButton(
                          tooltip: 'Xóa từ khóa',
                          onPressed: () {
                            _searchController.clear();
                            _onSearchChanged('');
                          },
                          icon: const Icon(
                            Icons.cancel_rounded,
                            size: 18,
                            color: AppColors.textMuted,
                          ),
                        )
                      : null,
                  filled: true,
                  fillColor: AppColors.surfaceWarm,
                  isDense: true,
                  contentPadding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 12,
                  ),
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(12),
                    borderSide: const BorderSide(color: AppColors.borderWarm),
                  ),
                  enabledBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(12),
                    borderSide: const BorderSide(color: AppColors.borderWarm),
                  ),
                  focusedBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(12),
                    borderSide: const BorderSide(
                      color: AppColors.pineDeep,
                      width: 1.4,
                    ),
                  ),
                ),
              ),
            ),
            const Divider(height: 1, color: AppColors.borderWarm),
            Flexible(
              child: _filteredItems.isEmpty
                  ? Padding(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 24,
                        vertical: 36,
                      ),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            Icons.location_off_outlined,
                            size: 36,
                            color: AppColors.textMuted,
                          ),
                          const SizedBox(height: 10),
                          Text(
                            'Không tìm thấy kết quả phù hợp',
                            textAlign: TextAlign.center,
                            style: AppTypography.bodyMedium.copyWith(
                              fontWeight: FontWeight.w600,
                              color: AppColors.textCharcoal,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'Thử nhập tên khác hoặc bỏ dấu tiếng Việt.',
                            textAlign: TextAlign.center,
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                            ),
                          ),
                        ],
                      ),
                    )
                  : ListView.separated(
                      shrinkWrap: true,
                      keyboardDismissBehavior:
                          ScrollViewKeyboardDismissBehavior.onDrag,
                      itemCount: _filteredItems.length,
                      separatorBuilder: (_, __) => const Divider(
                        height: 1,
                        indent: 16,
                        endIndent: 16,
                        color: AppColors.borderWarm,
                      ),
                      itemBuilder: (context, index) {
                        final item = _filteredItems[index];
                        final isSelected = _isItemSelected(item);
                        return InkWell(
                          onTap: () => Navigator.of(context).pop(item),
                          child: Container(
                            color: isSelected
                                ? AppColors.pineDeep.withValues(alpha: 0.08)
                                : null,
                            padding: const EdgeInsets.symmetric(
                              horizontal: 16,
                              vertical: 14,
                            ),
                            child: Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    widget.labelBuilder(item),
                                    style: AppTypography.bodyMedium.copyWith(
                                      color: isSelected
                                          ? AppColors.pineDeep
                                          : AppColors.textCharcoal,
                                      fontWeight: isSelected
                                          ? FontWeight.w700
                                          : FontWeight.w500,
                                    ),
                                  ),
                                ),
                                if (isSelected)
                                  const Icon(
                                    Icons.check_circle_rounded,
                                    size: 20,
                                    color: AppColors.pineDeep,
                                  ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
            ),
            SizedBox(height: mediaQuery.padding.bottom > 0 ? 8 : 12),
          ],
        ),
      ),
    );
  }
}
