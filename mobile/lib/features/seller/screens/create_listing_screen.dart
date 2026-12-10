import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/services/vn_location_service.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/retro_product_image.dart';
import '../../../core/widgets/status_pill_badge.dart';
import '../../../core/widgets/vn_location_picker_sheet.dart';
import '../../catalog/models/brand_model.dart';
import '../../catalog/models/category_model.dart';
import '../../catalog/viewmodels/catalog_search_view_model.dart';
import '../models/seller_product_item_model.dart';
import '../viewmodels/seller_product_form_view_model.dart';

/// Màn hình hợp nhất: Đăng bán sản phẩm mới (Giá cố định & Đấu giá trực tiếp)
class CreateListingScreen extends ConsumerStatefulWidget {
  final String initialTab;

  const CreateListingScreen({
    super.key,
    this.initialTab = 'buy_now',
  });

  @override
  ConsumerState<CreateListingScreen> createState() =>
      _CreateListingScreenState();
}

class _CreateListingScreenState extends ConsumerState<CreateListingScreen> {
  final _formKey = GlobalKey<FormState>();
  final _mediaSectionKey = GlobalKey();
  final _titleFieldKey = GlobalKey();
  final _categoryFieldKey = GlobalKey();
  final _brandFieldKey = GlobalKey();
  final _priceFieldKey = GlobalKey();
  final _defectSectionKey = GlobalKey();
  final _locationSectionKey = GlobalKey();
  final _authenticitySectionKey = GlobalKey();
  bool _hasAttemptedSubmit = false;

  late TextEditingController _titleController;
  late TextEditingController _descriptionController;
  late TextEditingController _priceController;
  late TextEditingController _quantityController;
  late TextEditingController _colorController;
  late TextEditingController _defectController;
  late TextEditingController _brandController;
  late TextEditingController _streetAddressController;
  late TextEditingController _provinceController;
  late TextEditingController _wardController;
  late TextEditingController _startPriceController;
  late TextEditingController _bidIncrementController;

  String? _selectedProvinceId;
  String? _selectedProvince;
  String? _selectedWard;
  bool _isLoadingLocations = false;

  final List<_OrderedPhotoEntry> _orderedPhotos = [];
  final List<_OrderedPhotoEntry> _defectPhotos = [];
  _OrderedPhotoEntry? _secondaryLabelPhoto;
  int _photoKeyCounter = 0;

  static const List<Duration> _auctionDurationPresets = [
    Duration(minutes: 15),
    Duration(hours: 1),
    Duration(hours: 24),
    Duration(days: 3),
  ];

  static const List<_ConditionOption> _conditions = [
    _ConditionOption('NEW_WITH_TAGS', 'Mới còn tag (100%)', 100),
    _ConditionOption('LIKE_NEW', 'Như mới (95%)', 95),
    _ConditionOption('GOOD', 'Tốt (85%)', 85),
    _ConditionOption('FAIR', 'Khá (70%)', 70),
    _ConditionOption('VINTAGE_WORN', 'Dấu ấn vintage (60%)', 60),
  ];

  String _auctionDurationLabel(Duration duration) {
    if (duration == const Duration(minutes: 15)) return '15 phút (Demo)';
    if (duration == const Duration(hours: 1)) return '1 giờ';
    if (duration == const Duration(hours: 24)) return '24 giờ';
    if (duration == const Duration(days: 3)) return '3 ngày';
    return '${duration.inMinutes} phút';
  }

  Duration _selectedAuctionPreset = const Duration(minutes: 15);

  Duration _selectedAuctionDuration(SellerProductFormViewModel vm) {
    final startsAt = vm.auctionStartsAt;
    final endsAt = vm.auctionEndsAt;

    if (startsAt != null && endsAt != null) {
      final currentDuration = endsAt.difference(startsAt);
      for (final preset in _auctionDurationPresets) {
        if (currentDuration == preset) return preset;
      }
    }
    return _selectedAuctionPreset;
  }

  void _setAuctionDuration(SellerProductFormViewModel vm, Duration duration) {
    final now = DateTime.now();
    setState(() {
      _selectedAuctionPreset = duration;
      vm.auctionDurationMinutes = duration.inMinutes;
      vm.auctionStartsAt = now;
      vm.auctionEndsAt = now.add(duration);
    });
  }

  static const String _defaultShippingCarrier = 'SPX Express';

  Future<void> _preloadLocations() async {
    try {
      await VnLocationService.instance.ensureLoaded();
    } catch (_) {
      // Sẽ tải lại khi người dùng bấm chọn Tỉnh/Thành phố.
    }
  }

  Future<bool> _ensureLocationsReady() async {
    if (VnLocationService.instance.isLoaded) return true;
    setState(() => _isLoadingLocations = true);
    try {
      await VnLocationService.instance.ensureLoaded();
      return true;
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Không thể tải danh sách địa chỉ Việt Nam: $e'),
          ),
        );
      }
      return false;
    } finally {
      if (mounted) setState(() => _isLoadingLocations = false);
    }
  }

  Future<void> _openProvincePicker(SellerProductFormViewModel vm) async {
    FocusScope.of(context).unfocus();
    final ready = await _ensureLocationsReady();
    if (!ready || !mounted) return;

    final provinces = VnLocationService.instance.provinces;
    VnProvince? currentProvince;
    if (_selectedProvinceId != null) {
      for (final p in provinces) {
        if (p.id == _selectedProvinceId) {
          currentProvince = p;
          break;
        }
      }
    }

    final picked = await showVnLocationPickerSheet<VnProvince>(
      context: context,
      title: 'Chọn Tỉnh / Thành phố',
      searchHint: 'Tìm Tỉnh/Thành phố (vd: Ho Chi Minh, Ha Noi...)',
      items: provinces,
      labelBuilder: (p) => p.name,
      searchKeyBuilder: (p) => p.searchKey,
      selectedItem: currentProvince,
      equals: (a, b) => a.id == b.id,
    );

    if (picked == null || !mounted) return;
    final provinceChanged = _selectedProvinceId != picked.id;
    setState(() {
      _selectedProvinceId = picked.id;
      _selectedProvince = picked.name;
      _provinceController.text = picked.name;
      if (provinceChanged) {
        _selectedWard = null;
        _wardController.clear();
      }
    });
    _syncLocationToViewModel(vm);
  }

  Future<void> _openWardPicker(SellerProductFormViewModel vm) async {
    FocusScope.of(context).unfocus();
    if (_selectedProvinceId == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Vui lòng chọn Tỉnh / Thành phố trước'),
        ),
      );
      return;
    }

    final ready = await _ensureLocationsReady();
    if (!ready || !mounted) return;

    final service = VnLocationService.instance;
    final wards = service.wardsForProvince(_selectedProvinceId);
    final currentWard = service.findWardByName(
      _selectedProvinceId!,
      _selectedWard,
    );

    final picked = await showVnLocationPickerSheet<VnWard>(
      context: context,
      title: 'Chọn Phường / Xã',
      subtitle: _selectedProvince,
      searchHint: 'Tìm Phường/Xã (vd: Ben Nghe, Hoan Kiem...)',
      items: wards,
      labelBuilder: (w) => w.name,
      searchKeyBuilder: (w) => w.searchKey,
      selectedItem: currentWard,
      equals: (a, b) => a.id == b.id,
    );

    if (picked == null || !mounted) return;
    setState(() {
      _selectedWard = picked.name;
      _wardController.text = picked.name;
    });
    _syncLocationToViewModel(vm);
  }

  String _composeLocationString() {
    final parts = <String>[
      _streetAddressController.text.trim(),
      if (_selectedWard != null && _selectedWard!.trim().isNotEmpty)
        _selectedWard!.trim(),
      if (_selectedProvince != null && _selectedProvince!.trim().isNotEmpty)
        _selectedProvince!.trim(),
    ].where((part) => part.isNotEmpty).toList();
    return parts.join(', ');
  }

  void _syncLocationToViewModel(SellerProductFormViewModel vm) {
    vm.setLocation(_composeLocationString());
  }

  void _syncSharedFieldsToViewModel(SellerProductFormViewModel vm) {
    vm.title = _titleController.text.trim();
    vm.description = _descriptionController.text.trim();
    _syncBrandFromText(vm, _brandController.text);
    vm.setColor(_colorController.text);
    vm.defectInfo = _defectController.text.trim();
    vm.setLocation(_composeLocationString());
    vm.setShippingNote(_defaultShippingCarrier);
  }

  void _updateFixedQuantity(SellerProductFormViewModel vm, int nextQuantity) {
    final safeQty = nextQuantity < 1 ? 1 : nextQuantity;
    _quantityController.value = TextEditingValue(
      text: '$safeQty',
      selection: TextSelection.collapsed(offset: '$safeQty'.length),
    );
    vm.setQuantity(safeQty);
  }

  List<CategoryModel> _flattenCategories(List<CategoryModel> categories) {
    final result = <CategoryModel>[];
    for (final parent in categories) {
      result.add(parent);
      if (parent.children.isNotEmpty) {
        result.addAll(parent.children);
      }
    }
    return result;
  }

  Future<void> _loadTaxonomy({bool forceRefresh = false}) async {
    await ref
        .read(catalogSearchViewModelProvider)
        .loadTaxonomy(forceRefresh: forceRefresh);
  }

  int _remainingLocalPhotoSlots(SellerProductFormViewModel vm) {
    final byLocalLimit = 8 - vm.imageFiles.length;
    final byTotalLimit = 10 - vm.imageUrls.length - vm.imageFiles.length;
    return byLocalLimit < byTotalLimit ? byLocalLimit : byTotalLimit;
  }

  Future<void> _pickImageWithSource({
    required ImageSource source,
    required ValueChanged<XFile> onPicked,
  }) async {
    try {
      final picked = await ImagePicker().pickImage(
        source: source,
        maxWidth: 1600,
        maxHeight: 1600,
        imageQuality: 80,
      );
      if (!mounted || picked == null) return;
      onPicked(picked);
    } catch (e) {
      if (mounted) {
        final actionLabel = source == ImageSource.camera
            ? 'mở máy ảnh'
            : 'chọn ảnh từ máy';
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Không thể $actionLabel: $e')),
        );
      }
    }
  }

  List<BrandModel> _availableTaxonomyBrands() {
    final taxonomy = ref.read(catalogSearchViewModelProvider).taxonomy;
    return taxonomy?.brands ?? const <BrandModel>[];
  }

  void _syncBrandFromText(SellerProductFormViewModel vm, String rawText) {
    final trimmed = rawText.trim();
    if (trimmed.isEmpty) {
      vm.setBrand(null, null);
      return;
    }

    final normalizedInput = VnLocationService.normalizeVietnamese(trimmed);
    BrandModel? exactMatch;
    for (final brand in _availableTaxonomyBrands()) {
      if (VnLocationService.normalizeVietnamese(brand.name) ==
          normalizedInput) {
        exactMatch = brand;
        break;
      }
    }

    if (exactMatch != null) {
      vm.setBrand(exactMatch.id, exactMatch.name);
    } else {
      vm.setBrand(null, trimmed);
    }
  }

  Future<void> _openBrandPickerSheet(SellerProductFormViewModel vm) async {
    FocusScope.of(context).unfocus();
    final taxonomyVm = ref.read(catalogSearchViewModelProvider);
    if ((taxonomyVm.taxonomy?.brands.isEmpty ?? true) &&
        !taxonomyVm.isLoadingTaxonomy) {
      await _loadTaxonomy();
    }
    if (!mounted) return;

    final brands = _availableTaxonomyBrands();
    final result = await showModalBottomSheet<({int? id, String name})>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.transparent,
      builder: (sheetCtx) => _BrandPickerBottomSheet(
        brands: brands,
        selectedBrandId: vm.brandId,
        initialQuery: _brandController.text.trim(),
      ),
    );

    if (result == null || !mounted) return;
    _brandController.text = result.name;
    vm.setBrand(result.id, result.name);
    if (_hasAttemptedSubmit) {
      _formKey.currentState?.validate();
    }
  }

  void _addProductImageFile(SellerProductFormViewModel vm, XFile file) {
    if (_remainingLocalPhotoSlots(vm) <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Bạn đã đạt giới hạn tối đa ảnh cho bài đăng này.'),
        ),
      );
      return;
    }
    vm.addImageFiles([file]);
  }

  void _addDefectPhoto({XFile? file, String? url}) {
    if (_defectPhotos.length >= 5) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Bạn đã đạt giới hạn tối đa 5 ảnh chi tiết lỗi.'),
        ),
      );
      return;
    }
    setState(() {
      _defectPhotos.add(
        _OrderedPhotoEntry(
          keyId: 'defect_${_photoKeyCounter++}',
          file: file,
          url: url,
        ),
      );
    });
  }

  void _replaceDefectPhoto(int index, {XFile? file, String? url}) {
    if (index < 0 || index >= _defectPhotos.length) return;
    setState(() {
      _defectPhotos[index] = _OrderedPhotoEntry(
        keyId: 'defect_${_photoKeyCounter++}',
        file: file,
        url: url,
      );
    });
  }

  void _removeDefectPhoto(int index) {
    if (index < 0 || index >= _defectPhotos.length) return;
    setState(() {
      _defectPhotos.removeAt(index);
    });
  }

  void _addLabelPhoto(
    SellerProductFormViewModel vm, {
    XFile? file,
    String? url,
  }) {
    if (!vm.hasLabelImage) {
      if (file != null) {
        vm.setLabelImageFile(file);
      } else if (url != null) {
        vm.setLabelImageUrl(url);
      }
      return;
    }
    if (_secondaryLabelPhoto == null) {
      setState(() {
        _secondaryLabelPhoto = _OrderedPhotoEntry(
          keyId: 'label_extra_${_photoKeyCounter++}',
          file: file,
          url: url,
        );
      });
    }
  }

  void _removeLabelPhoto(SellerProductFormViewModel vm, int index) {
    if (index == 0) {
      final secondary = _secondaryLabelPhoto;
      if (secondary != null) {
        if (secondary.isLocal && secondary.file != null) {
          vm.setLabelImageFile(secondary.file!);
        } else if (secondary.url != null && secondary.url!.trim().isNotEmpty) {
          vm.setLabelImageUrl(secondary.url!.trim());
        }
        setState(() {
          _secondaryLabelPhoto = null;
        });
      } else {
        vm.clearLabelImage();
      }
    } else if (index == 1) {
      setState(() {
        _secondaryLabelPhoto = null;
      });
    }
  }

  List<_OrderedPhotoEntry> _syncOrderedPhotos(SellerProductFormViewModel vm) {
    final remainingUrls = List<String>.from(vm.imageUrls);
    final remainingFiles = List<XFile>.from(vm.imageFiles);

    _orderedPhotos.removeWhere((entry) {
      if (entry.isLocal) {
        return !remainingFiles.remove(entry.file);
      }
      return !remainingUrls.remove(entry.url);
    });

    for (final url in remainingUrls) {
      _orderedPhotos.add(
        _OrderedPhotoEntry(
          keyId: 'url_${_photoKeyCounter++}',
          url: url,
        ),
      );
    }
    for (final file in remainingFiles) {
      _orderedPhotos.add(
        _OrderedPhotoEntry(
          keyId: 'file_${_photoKeyCounter++}',
          file: file,
        ),
      );
    }

    return _orderedPhotos;
  }

  void _handleReorderPhotos(
    SellerProductFormViewModel vm,
    int oldIndex,
    int newIndex,
  ) {
    setState(() {
      if (newIndex > oldIndex) {
        newIndex -= 1;
      }
      final moved = _orderedPhotos.removeAt(oldIndex);
      _orderedPhotos.insert(newIndex, moved);
      vm.imageUrls
        ..clear()
        ..addAll(
          _orderedPhotos
              .where((e) => !e.isLocal && e.url != null)
              .map((e) => e.url!),
        );
      vm.imageFiles
        ..clear()
        ..addAll(
          _orderedPhotos
              .where((e) => e.isLocal && e.file != null)
              .map((e) => e.file!),
        );
    });
  }

  void _removeOrderedPhoto(SellerProductFormViewModel vm, int index) {
    if (index < 0 || index >= _orderedPhotos.length) return;
    final entry = _orderedPhotos[index];
    setState(() {
      _orderedPhotos.removeAt(index);
    });
    if (entry.isLocal && entry.file != null) {
      final fileIdx = vm.imageFiles.indexOf(entry.file!);
      if (fileIdx >= 0) {
        vm.removeImageFile(fileIdx);
      }
    } else if (!entry.isLocal && entry.url != null) {
      final urlIdx = vm.imageUrls.indexOf(entry.url!);
      if (urlIdx >= 0) {
        vm.removeImageUrl(urlIdx);
      }
    }
  }

  void _openPhotoSourceSheet({
    required String title,
    required ValueChanged<XFile> onPickedFile,
  }) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (ctx) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 18),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 36,
                  height: 4,
                  decoration: BoxDecoration(
                    color: _inputBorder,
                    borderRadius: BorderRadius.circular(99),
                  ),
                ),
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      title,
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 16,
                        color: _textPrimary,
                      ),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded, color: _textSecondary),
                    visualDensity: VisualDensity.compact,
                    onPressed: () => Navigator.pop(ctx),
                  ),
                ],
              ),
              const SizedBox(height: 6),
              _buildPhotoSourceOption(
                icon: Icons.photo_camera_outlined,
                title: 'Chụp ảnh',
                subtitle: 'Mở camera để chụp trực tiếp',
                onTap: () {
                  Navigator.pop(ctx);
                  _pickImageWithSource(
                    source: ImageSource.camera,
                    onPicked: onPickedFile,
                  );
                },
              ),
              _buildPhotoSourceOption(
                icon: Icons.photo_library_outlined,
                title: 'Tải ảnh từ máy',
                subtitle: 'Chọn ảnh có sẵn trong thư viện',
                onTap: () {
                  Navigator.pop(ctx);
                  _pickImageWithSource(
                    source: ImageSource.gallery,
                    onPicked: onPickedFile,
                  );
                },
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildPhotoSourceOption({
    required IconData icon,
    required String title,
    required String subtitle,
    required VoidCallback onTap,
  }) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 10),
        child: Row(
          children: [
            Container(
              width: 40,
              height: 40,
              decoration: BoxDecoration(
                color: activeLightBg,
                borderRadius: BorderRadius.circular(11),
              ),
              child: Icon(icon, size: 20, color: activeDarkText),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: const TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w700,
                      color: _textPrimary,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    subtitle,
                    style: const TextStyle(
                      fontSize: 12,
                      color: _textSecondary,
                    ),
                  ),
                ],
              ),
            ),
            const Icon(
              Icons.chevron_right_rounded,
              size: 20,
              color: Color(0xFF94A3B8),
            ),
          ],
        ),
      ),
    );
  }

  static const String _defaultQuantity = '1';
  static const String _defaultBidIncrement = '10000';

  bool _allowPop = false;
  bool _isExitDialogOpen = false;

  bool _hasUnsavedInput(SellerProductFormViewModel vm) {
    final hasPhotos = _syncOrderedPhotos(vm).isNotEmpty ||
        _defectPhotos.isNotEmpty ||
        _secondaryLabelPhoto != null ||
        vm.hasLabelImage ||
        vm.hasVerificationImage;
    if (hasPhotos) return true;

    final hasText = _titleController.text.trim().isNotEmpty ||
        _descriptionController.text.trim().isNotEmpty ||
        _priceController.text.trim().isNotEmpty ||
        _startPriceController.text.trim().isNotEmpty ||
        _defectController.text.trim().isNotEmpty ||
        _brandController.text.trim().isNotEmpty ||
        _colorController.text.trim().isNotEmpty ||
        _quantityController.text.trim() != _defaultQuantity ||
        _bidIncrementController.text.trim() != _defaultBidIncrement ||
        _selectedProvince != null ||
        _selectedWard != null ||
        _streetAddressController.text.trim().isNotEmpty;
    if (hasText) return true;

    if (vm.categoryId != null || vm.authenticityCommitted) {
      return true;
    }
    return false;
  }

  void _exitScreen() {
    if (!mounted) return;
    setState(() {
      _allowPop = true;
    });
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      if (context.canPop()) {
        context.pop();
      } else {
        Navigator.of(context).maybePop();
      }
    });
  }

  Future<void> _handleAttemptExit(SellerProductFormViewModel vm) async {
    if (!_hasUnsavedInput(vm)) {
      _exitScreen();
      return;
    }

    if (_isExitDialogOpen) return;
    _isExitDialogOpen = true;

    final shouldLeave = await showDialog<bool>(
      context: context,
      barrierDismissible: true,
      builder: (dialogCtx) => AlertDialog(
        backgroundColor: Colors.white,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: const BorderSide(color: _cardBorder),
        ),
        titlePadding: const EdgeInsets.fromLTRB(20, 20, 20, 8),
        contentPadding: const EdgeInsets.fromLTRB(20, 0, 20, 18),
        actionsPadding: const EdgeInsets.fromLTRB(20, 0, 20, 18),
        title: const Text(
          'Rời khỏi trang đăng bán?',
          style: TextStyle(
            fontSize: 17,
            fontWeight: FontWeight.w700,
            color: _textPrimary,
          ),
        ),
        content: const Text(
          'Nội dung bài đăng bạn đang nhập sẽ bị mất nếu chưa lưu bản nháp. Bạn có chắc chắn muốn thoát không?',
          style: TextStyle(
            fontSize: 13.5,
            color: _textSecondary,
            height: 1.45,
          ),
        ),
        actions: [
          Row(
            children: [
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: ElevatedButton(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: activeColor,
                      foregroundColor: Colors.white,
                      elevation: 0,
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    onPressed: () => Navigator.of(dialogCtx).pop(false),
                    child: const Text(
                      'Ở lại',
                      style: TextStyle(
                        fontWeight: FontWeight.w700,
                        color: Colors.white,
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: ElevatedButton(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: _requiredRed,
                      foregroundColor: Colors.white,
                      elevation: 0,
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    onPressed: () => Navigator.of(dialogCtx).pop(true),
                    child: const Text(
                      'Vẫn thoát',
                      style: TextStyle(
                        fontWeight: FontWeight.w700,
                        color: Colors.white,
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );

    _isExitDialogOpen = false;
    if (shouldLeave == true) {
      _exitScreen();
    }
  }

  @override
  void initState() {
    super.initState();
    _titleController = TextEditingController();
    _descriptionController = TextEditingController();
    _priceController = TextEditingController();
    _quantityController = TextEditingController(text: _defaultQuantity);
    _colorController = TextEditingController();
    _defectController = TextEditingController();
    _brandController = TextEditingController();
    _streetAddressController = TextEditingController();
    _provinceController = TextEditingController();
    _wardController = TextEditingController();
    _startPriceController = TextEditingController();
    _bidIncrementController = TextEditingController(text: _defaultBidIncrement);
    _preloadLocations();

    WidgetsBinding.instance.addPostFrameCallback((_) {
      final vm = ref.read(sellerProductFormViewModelProvider);
      final initialType =
          widget.initialTab.trim().toLowerCase() == 'auction'
              ? 'AUCTION'
              : 'FIXED_PRICE';
      vm.initForCreate(initialListingType: initialType);
      vm.setLocation(_composeLocationString());
      vm.setShippingNote(_defaultShippingCarrier);
      if (initialType == 'AUCTION') {
        vm.minBidIncrement =
            double.tryParse(_bidIncrementController.text.trim()) ?? 10000.0;
        _setAuctionDuration(vm, const Duration(minutes: 15));
      }
      _loadTaxonomy();
    });
  }

  @override
  void dispose() {
    _titleController.dispose();
    _descriptionController.dispose();
    _priceController.dispose();
    _quantityController.dispose();
    _colorController.dispose();
    _defectController.dispose();
    _brandController.dispose();
    _streetAddressController.dispose();
    _provinceController.dispose();
    _wardController.dispose();
    _startPriceController.dispose();
    _bidIncrementController.dispose();
    super.dispose();
  }

  static const Color _pageBackground = Color(0xFFF8FAFC);
  static const Color _fixedPrimary = Color(0xFF148F68);
  static const Color _fixedLightBg = Color(0xFFECFDF5);
  static const Color _fixedDarkText = Color(0xFF065F46);
  static const Color _fixedSoftBorder = Color(0xFFA7F3D0);

  static const Color _auctionPrimary = Color(0xFFEA580C);
  static const Color _auctionLightBg = Color(0xFFFFF7ED);
  static const Color _auctionDarkText = Color(0xFF9A3412);
  static const Color _auctionSoftBorder = Color(0xFFFED7AA);

  static const Color _cardBorder = Color(0xFFE2E8F0);
  static const Color _inputBorder = Color(0xFFCBD5E1);
  static const Color _textSecondary = Color(0xFF475569);
  static const Color _textPrimary = Color(0xFF1E293B);
  static const Color _requiredRed = Color(0xFFDC2626);

  bool get _isAuctionMode =>
      ref.read(sellerProductFormViewModelProvider).listingType == 'AUCTION';

  Color get activeColor => _isAuctionMode ? _auctionPrimary : _fixedPrimary;
  Color get activeLightBg => _isAuctionMode ? _auctionLightBg : _fixedLightBg;
  Color get activeDarkText =>
      _isAuctionMode ? _auctionDarkText : _fixedDarkText;
  Color get _activeSoftBorder =>
      _isAuctionMode ? _auctionSoftBorder : _fixedSoftBorder;

  BoxDecoration _sectionCardDecoration({Color? borderColor}) {
    return BoxDecoration(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      border: Border.all(color: borderColor ?? _cardBorder, width: 1),
      boxShadow: const [
        BoxShadow(
          color: Color(0x0A0F172A),
          blurRadius: 12,
          offset: Offset(0, 4),
        ),
      ],
    );
  }

  InputDecoration _editorialInputDecoration({
    String? labelText,
    String? hintText,
    String? helperText,
    String? errorText,
    Widget? prefixIcon,
    Widget? suffixIcon,
    bool alignLabelWithHint = false,
  }) {
    final radius = BorderRadius.circular(12);
    return InputDecoration(
      labelText: labelText,
      hintText: hintText,
      helperText: helperText,
      errorText: errorText,
      prefixIcon: prefixIcon,
      suffixIcon: suffixIcon,
      alignLabelWithHint: alignLabelWithHint,
      filled: true,
      fillColor: _pageBackground,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      hintStyle: AppTypography.bodySmall.copyWith(
        color: const Color(0xFF94A3B8),
      ),
      border: OutlineInputBorder(
        borderRadius: radius,
        borderSide: const BorderSide(color: _inputBorder),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: radius,
        borderSide: const BorderSide(color: _inputBorder),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: radius,
        borderSide: BorderSide(color: activeColor, width: 1.5),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: radius,
        borderSide: const BorderSide(color: AppColors.priceCrimson),
      ),
      focusedErrorBorder: OutlineInputBorder(
        borderRadius: radius,
        borderSide: const BorderSide(color: AppColors.priceCrimson, width: 1.5),
      ),
    );
  }

  Widget _buildLabeledField({
    required String label,
    required Widget child,
  }) {
    const baseStyle = TextStyle(
      fontSize: 14,
      fontWeight: FontWeight.w600,
      color: Color(0xFF1E293B),
      height: 1.3,
    );
    const requiredStyle = TextStyle(
      fontSize: 14,
      fontWeight: FontWeight.w700,
      color: _requiredRed,
      height: 1.3,
    );

    final pattern = RegExp(r'(\(Bắt buộc\)|\*)');
    final spans = <TextSpan>[];
    int lastEnd = 0;

    for (final match in pattern.allMatches(label)) {
      if (match.start > lastEnd) {
        spans.add(
          TextSpan(
            text: label.substring(lastEnd, match.start),
            style: baseStyle,
          ),
        );
      }
      spans.add(
        TextSpan(
          text: match.group(0),
          style: requiredStyle,
        ),
      );
      lastEnd = match.end;
    }

    if (lastEnd < label.length) {
      spans.add(
        TextSpan(
          text: label.substring(lastEnd),
          style: baseStyle,
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text.rich(TextSpan(children: spans)),
        const SizedBox(height: 6),
        child,
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerProductFormViewModelProvider);
    final isAuction = vm.listingType == 'AUCTION';

    return PopScope(
      canPop: _allowPop,
      onPopInvokedWithResult: (didPop, result) {
        if (didPop) return;
        _handleAttemptExit(vm);
      },
      child: Scaffold(
        backgroundColor: _pageBackground,
        appBar: AppBar(
          backgroundColor: _pageBackground,
          elevation: 0,
          scrolledUnderElevation: 0,
          leading: IconButton(
            icon: const Icon(Icons.arrow_back_rounded, color: _textPrimary),
            tooltip: 'Quay lại',
            onPressed: () => _handleAttemptExit(vm),
          ),
          title: Text(
            'Đăng bán sản phẩm mới',
            style: AppTypography.headingMedium.copyWith(
              fontSize: 19,
              color: _textPrimary,
            ),
          ),
          actions: [
            TextButton.icon(
              onPressed: () => _showPreviewSheet(vm),
              style: TextButton.styleFrom(
                foregroundColor: activeColor,
              ),
              icon: const Icon(Icons.visibility_outlined, size: 18),
              label: const Text(
                'Xem trước',
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5),
              ),
            ),
            const SizedBox(width: 4),
          ],
        ),
        bottomNavigationBar: _buildBottomActionBar(vm),
        body: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
            child: Form(
              key: _formKey,
              autovalidateMode: _hasAttemptedSubmit
                  ? AutovalidateMode.onUserInteraction
                  : AutovalidateMode.disabled,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // 1. Listing Type Toggle (Fixed Price vs Auction)
                  _buildListingTypeSelector(vm),
                  const SizedBox(height: 16),

                  // 2. Unified Media & Verification Card (4 clear sections)
                  KeyedSubtree(
                    key: _mediaSectionKey,
                    child: _buildMediaAndVerificationCard(vm),
                  ),
                  const SizedBox(height: 16),

                  // 3. Basic Information Card
                  _buildBasicInfoSection(vm, isAuction),
                  const SizedBox(height: 16),

                  // 4. Condition & Defect Info
                  KeyedSubtree(
                    key: _defectSectionKey,
                    child: _buildConditionAndDefectSection(vm),
                  ),
                  const SizedBox(height: 16),

                  // 5. Location & Shipping Options
                  KeyedSubtree(
                    key: _locationSectionKey,
                    child: _buildLocationAndShippingSection(vm),
                  ),
                  const SizedBox(height: 16),

                  // 6. Mandatory Authenticity Commitment Checkbox
                  KeyedSubtree(
                    key: _authenticitySectionKey,
                    child: _buildAuthenticityCommitmentSection(vm),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }


  Widget _buildListingTypeSelector(SellerProductFormViewModel vm) {
    final isFixed = vm.listingType == 'FIXED_PRICE';
    final isAuction = vm.listingType == 'AUCTION';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: _cardBorder),
            boxShadow: const [
              BoxShadow(
                color: Color(0x080F172A),
                blurRadius: 8,
                offset: Offset(0, 2),
              ),
            ],
          ),
          child: Row(
            children: [
              Expanded(
                child: InkWell(
                  onTap: () {
                    if (isFixed) return;
                    vm.setListingType('FIXED_PRICE');
                    _syncSharedFieldsToViewModel(vm);
                    vm.price =
                        double.tryParse(_priceController.text.trim()) ?? 0.0;
                    vm.quantity =
                        int.tryParse(_quantityController.text.trim()) ?? 1;
                  },
                  borderRadius: BorderRadius.circular(10),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 180),
                    padding: const EdgeInsets.symmetric(vertical: 11),
                    decoration: BoxDecoration(
                      color: isFixed ? activeColor : Colors.transparent,
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Center(
                      child: Text(
                        'Bán giá cố định',
                        style: TextStyle(
                          fontSize: 13.5,
                          fontWeight:
                              isFixed ? FontWeight.w700 : FontWeight.w600,
                          color: isFixed ? Colors.white : _textSecondary,
                        ),
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 4),
              Expanded(
                child: InkWell(
                  onTap: () {
                    if (isAuction) return;
                    vm.setListingType('AUCTION');
                    _syncSharedFieldsToViewModel(vm);
                    final startPrice =
                        double.tryParse(_startPriceController.text.trim()) ??
                            0.0;
                    vm.startingPrice = startPrice;
                    vm.price = startPrice;
                    vm.minBidIncrement =
                        double.tryParse(_bidIncrementController.text.trim()) ??
                            10000.0;
                    if (vm.auctionStartsAt == null ||
                        vm.auctionEndsAt == null) {
                      _setAuctionDuration(vm, _selectedAuctionPreset);
                    }
                  },
                  borderRadius: BorderRadius.circular(10),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 180),
                    padding: const EdgeInsets.symmetric(vertical: 11),
                    decoration: BoxDecoration(
                      color: isAuction ? activeColor : Colors.transparent,
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Center(
                      child: Text(
                        'Đấu giá trực tiếp',
                        style: TextStyle(
                          fontSize: 13.5,
                          fontWeight:
                              isAuction ? FontWeight.w700 : FontWeight.w600,
                          color: isAuction ? Colors.white : _textSecondary,
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildMediaAndVerificationCard(SellerProductFormViewModel vm) {
    final orderedPhotos = _syncOrderedPhotos(vm);

    final labelPhotos = <_OrderedPhotoEntry>[
      if (vm.labelImageFile != null)
        _OrderedPhotoEntry(
          keyId: 'label_primary_file',
          file: vm.labelImageFile,
        )
      else if (vm.labelImageUrl != null && vm.labelImageUrl!.trim().isNotEmpty)
        _OrderedPhotoEntry(
          keyId: 'label_primary_url',
          url: vm.labelImageUrl!.trim(),
        ),
      if (_secondaryLabelPhoto != null) _secondaryLabelPhoto!,
    ];

    final _OrderedPhotoEntry? identityPhoto = vm.verificationImageFile != null
        ? _OrderedPhotoEntry(
            keyId: 'identity_file',
            file: vm.verificationImageFile,
          )
        : (vm.verificationImageUrl != null &&
                vm.verificationImageUrl!.trim().isNotEmpty)
            ? _OrderedPhotoEntry(
                keyId: 'identity_url',
                url: vm.verificationImageUrl!.trim(),
              )
            : null;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _sectionCardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                Icons.collections_outlined,
                size: 19,
                color: activeColor,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Hình ảnh & Xác thực',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 16,
                    color: _textPrimary,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),

          // 1. Ảnh sản phẩm (Bắt buộc)
          _buildMediaSubSection(
            title: 'Ảnh sản phẩm',
            isRequired: true,
            counterText: '${orderedPhotos.length}/10',
            hasValue: orderedPhotos.isNotEmpty,
            description:
                'Ảnh sản phẩm hiển thị công khai trên trang bán. Kéo ảnh lên đầu để đặt làm Ảnh bìa.',
            content: orderedPhotos.isEmpty
                ? _buildAddPhotoSlot(
                    slotKey: const Key('slot_product_images'),
                    onTap: () => _openPhotoSourceSheet(
                      title: 'Thêm ảnh sản phẩm',
                      onPickedFile: (file) => _addProductImageFile(vm, file),
                    ),
                  )
                : SizedBox(
                    height: 92,
                    child: ReorderableListView.builder(
                      scrollDirection: Axis.horizontal,
                      buildDefaultDragHandles: false,
                      itemCount: orderedPhotos.length,
                      onReorder: (oldIndex, newIndex) =>
                          _handleReorderPhotos(vm, oldIndex, newIndex),
                      proxyDecorator: (child, index, animation) {
                        return Material(
                          color: Colors.transparent,
                          elevation: 6,
                          borderRadius: BorderRadius.circular(12),
                          child: child,
                        );
                      },
                      footer: orderedPhotos.length < 10
                          ? Padding(
                              padding: const EdgeInsets.only(left: 10),
                              child: _buildAddPhotoSlot(
                                slotKey: const Key('slot_product_images'),
                                onTap: () => _openPhotoSourceSheet(
                                  title: 'Thêm ảnh sản phẩm',
                                  onPickedFile: (file) =>
                                      _addProductImageFile(vm, file),
                                ),
                              ),
                            )
                          : null,
                      itemBuilder: (context, index) {
                        final entry = orderedPhotos[index];
                        return ReorderableDragStartListener(
                          key: ValueKey(entry.keyId),
                          index: index,
                          child: Padding(
                            padding: EdgeInsets.only(
                              right: index == orderedPhotos.length - 1 ? 0 : 10,
                            ),
                            child: _buildOrderedPhotoTile(
                              vm: vm,
                              entry: entry,
                              index: index,
                            ),
                          ),
                        );
                      },
                    ),
                  ),
          ),

          const Divider(height: 26, thickness: 1, color: _cardBorder),

          // 2. Ảnh chi tiết lỗi (Tùy chọn)
          _buildMediaSubSection(
            title: 'Ảnh chi tiết lỗi',
            isRequired: false,
            counterText: '${_defectPhotos.length}/5',
            hasValue: _defectPhotos.isNotEmpty,
            description:
                'Nếu sản phẩm có vết xước, sờn vải hoặc khuyết điểm, hãy chụp cận cảnh tại đây.',
            content: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (int i = 0; i < _defectPhotos.length; i++) ...[
                    _buildPhotoPreviewTile(
                      entry: _defectPhotos[i],
                      title: 'Ảnh chi tiết lỗi ${i + 1}',
                      onRemove: () => _removeDefectPhoto(i),
                      onTap: () => _openPhotoSourceSheet(
                        title: 'Đổi ảnh chi tiết lỗi',
                        onPickedFile: (file) =>
                            _replaceDefectPhoto(i, file: file),
                      ),
                    ),
                    if (i < _defectPhotos.length - 1 ||
                        _defectPhotos.length < 5)
                      const SizedBox(width: 10),
                  ],
                  if (_defectPhotos.length < 5)
                    _buildAddPhotoSlot(
                      slotKey: const Key('slot_defect_images'),
                      onTap: () => _openPhotoSourceSheet(
                        title: 'Thêm ảnh chi tiết lỗi',
                        onPickedFile: (file) => _addDefectPhoto(file: file),
                      ),
                    ),
                ],
              ),
            ),
          ),

          const Divider(height: 26, thickness: 1, color: _cardBorder),

          // 3. Ảnh xác thực sản phẩm (Bắt buộc) -> label_image_url
          _buildMediaSubSection(
            sectionKey: const Key('slot_label_verification_image'),
            title: 'Ảnh xác thực sản phẩm',
            isRequired: true,
            counterText: '${labelPhotos.length}/2',
            hasValue: labelPhotos.isNotEmpty,
            description:
                'Chụp rõ tem mác, hóa đơn mua hàng, số series hoặc chi tiết nhận diện.',
            content: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (int i = 0; i < labelPhotos.length; i++) ...[
                    _buildPhotoPreviewTile(
                      entry: labelPhotos[i],
                      title: 'Ảnh xác thực ${i + 1}',
                      highlightBorder: true,
                      onRemove: () => _removeLabelPhoto(vm, i),
                      onTap: () => _openPhotoSourceSheet(
                        title: 'Đổi ảnh xác thực sản phẩm',
                        onPickedFile: (file) {
                          if (i == 0) {
                            vm.setLabelImageFile(file);
                          } else {
                            setState(() {
                              _secondaryLabelPhoto = _OrderedPhotoEntry(
                                keyId: 'label_extra_${_photoKeyCounter++}',
                                file: file,
                              );
                            });
                          }
                        },
                      ),
                    ),
                    if (i < labelPhotos.length - 1 || labelPhotos.length < 2)
                      const SizedBox(width: 10),
                  ],
                  if (labelPhotos.length < 2)
                    _buildAddPhotoSlot(
                      onTap: () => _openPhotoSourceSheet(
                        title: 'Thêm ảnh xác thực sản phẩm',
                        onPickedFile: (file) => _addLabelPhoto(vm, file: file),
                      ),
                    ),
                ],
              ),
            ),
          ),

          const Divider(height: 26, thickness: 1, color: _cardBorder),

          // 4. Ảnh định danh chống ảnh mạng (Bắt buộc) -> verification_image_url
          _buildMediaSubSection(
            sectionKey: const Key('slot_identity_verification_image'),
            title: 'Ảnh định danh chống ảnh mạng',
            isRequired: true,
            counterText: identityPhoto != null ? '1/1' : '0/1',
            hasValue: identityPhoto != null,
            description:
                'Chụp sản phẩm cạnh bằng chứng thời gian thực (giấy ghi ngày, tháng, giờ chụp kèm tên shop). Chỉ hiển thị cho quản trị viên kiểm duyệt.',
            content: identityPhoto != null
                ? _buildPhotoPreviewTile(
                    entry: identityPhoto,
                    title: 'Ảnh định danh chống ảnh mạng',
                    highlightBorder: true,
                    showLockBadge: true,
                    onRemove: vm.clearVerificationImage,
                    onTap: () => _openPhotoSourceSheet(
                      title: 'Đổi ảnh định danh',
                      onPickedFile: vm.setVerificationImageFile,
                    ),
                  )
                : _buildAddPhotoSlot(
                    showLockBadge: true,
                    onTap: () => _openPhotoSourceSheet(
                      title: 'Thêm ảnh định danh',
                      onPickedFile: vm.setVerificationImageFile,
                    ),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildMediaSubSection({
    Key? sectionKey,
    required String title,
    required bool isRequired,
    required String counterText,
    required bool hasValue,
    required String description,
    required Widget content,
  }) {
    return Column(
      key: sectionKey,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            Expanded(
              child: Row(
                children: [
                  Flexible(
                    child: Text(
                      title,
                      style: const TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                        color: _textPrimary,
                        height: 1.3,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Container(
                    padding:
                        const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                    decoration: BoxDecoration(
                      color: isRequired
                          ? const Color(0xFFFEF2F2)
                          : const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(6),
                      border: Border.all(
                        color:
                            isRequired ? const Color(0xFFFECACA) : _cardBorder,
                      ),
                    ),
                    child: Text(
                      isRequired ? 'Bắt buộc' : 'Tùy chọn',
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w700,
                        color: isRequired
                            ? AppColors.priceCrimson
                            : _textSecondary,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
              decoration: BoxDecoration(
                color: hasValue ? activeLightBg : _pageBackground,
                borderRadius: DesignTokens.borderRadiusFull,
              ),
              child: Text(
                counterText,
                style: AppTypography.caption.copyWith(
                  fontSize: 11,
                  color: hasValue ? activeDarkText : _textSecondary,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 5),
        Text(
          description,
          style: const TextStyle(
            fontSize: 12.5,
            color: _textSecondary,
            height: 1.4,
          ),
        ),
        const SizedBox(height: 10),
        content,
      ],
    );
  }

  Widget _buildAddPhotoSlot({
    Key? slotKey,
    required VoidCallback onTap,
    bool showLockBadge = false,
  }) {
    return InkWell(
      key: slotKey,
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Stack(
        children: [
          Container(
            width: 92,
            height: 92,
            decoration: BoxDecoration(
              color: _pageBackground,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: activeColor.withValues(alpha: 0.45),
                width: 1.2,
              ),
            ),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Container(
                  width: 30,
                  height: 30,
                  decoration: BoxDecoration(
                    color: activeLightBg,
                    shape: BoxShape.circle,
                  ),
                  child: Icon(
                    Icons.add_rounded,
                    size: 20,
                    color: activeColor,
                  ),
                ),
                const SizedBox(height: 6),
                Text(
                  '+ Thêm ảnh',
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                    color: activeDarkText,
                  ),
                ),
              ],
            ),
          ),
          if (showLockBadge)
            Positioned(
              top: 5,
              left: 5,
              child: Container(
                padding: const EdgeInsets.all(3),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(6),
                  border: Border.all(color: _cardBorder),
                ),
                child: Icon(
                  Icons.lock_outline_rounded,
                  size: 12,
                  color: activeDarkText,
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildPhotoPreviewTile({
    required _OrderedPhotoEntry entry,
    required String title,
    required VoidCallback onRemove,
    VoidCallback? onTap,
    bool highlightBorder = false,
    bool showLockBadge = false,
  }) {
    return Stack(
      children: [
        GestureDetector(
          onTap: onTap,
          child: Container(
            width: 92,
            height: 92,
            decoration: BoxDecoration(
              color: _pageBackground,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: highlightBorder ? activeColor : _cardBorder,
                width: highlightBorder ? 1.5 : 1,
              ),
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(10.5),
              child: entry.isLocal && entry.file != null
                  ? FutureBuilder<Uint8List>(
                      future: entry.file!.readAsBytes(),
                      builder: (context, snapshot) => snapshot.hasData
                          ? Image.memory(
                              snapshot.data!,
                              width: 92,
                              height: 92,
                              fit: BoxFit.cover,
                            )
                          : Container(
                              color: _pageBackground,
                              child: Center(
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: activeColor,
                                ),
                              ),
                            ),
                    )
                  : RetroProductImage(
                      imageUrl: entry.url ?? '',
                      title: title,
                      productId: 0,
                      fit: BoxFit.cover,
                    ),
            ),
          ),
        ),
        if (showLockBadge)
          Positioned(
            top: 5,
            left: 5,
            child: Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: Colors.black.withValues(alpha: 0.62),
                borderRadius: BorderRadius.circular(6),
              ),
              child: const Icon(
                Icons.lock_outline_rounded,
                size: 12,
                color: Colors.white,
              ),
            ),
          ),
        Positioned(
          top: 4,
          right: 4,
          child: InkWell(
            onTap: onRemove,
            child: const CircleAvatar(
              radius: 10,
              backgroundColor: Colors.black54,
              child: Icon(Icons.close, size: 12, color: Colors.white),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildAuthenticityCommitmentSection(SellerProductFormViewModel vm) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: _sectionCardDecoration(
        borderColor: vm.authenticityCommitted ? activeColor : _cardBorder,
      ),
      child: InkWell(
        onTap: () => vm.setAuthenticityCommitted(!vm.authenticityCommitted),
        borderRadius: BorderRadius.circular(12),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Checkbox(
              key: const Key('checkbox_authenticity_committed'),
              value: vm.authenticityCommitted,
              activeColor: activeColor,
              visualDensity: VisualDensity.compact,
              onChanged: (value) => vm.setAuthenticityCommitted(value ?? false),
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  'Tôi cam kết sản phẩm đúng nguồn gốc, đúng mô tả tình trạng và chịu trách nhiệm hoàn tiền nếu phát hiện hàng giả.',
                  style: AppTypography.bodySmall.copyWith(
                    color: _textPrimary,
                    fontWeight: FontWeight.w600,
                    height: 1.4,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildOrderedPhotoTile({
    required SellerProductFormViewModel vm,
    required _OrderedPhotoEntry entry,
    required int index,
  }) {
    final isPrimary = index == 0;

    return Stack(
      children: [
        Container(
          width: 92,
          height: 92,
          decoration: BoxDecoration(
            color: _pageBackground,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: isPrimary ? activeColor : _cardBorder,
              width: isPrimary ? 2 : 1,
            ),
          ),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(10.5),
            child: entry.isLocal && entry.file != null
                ? FutureBuilder<Uint8List>(
                    future: entry.file!.readAsBytes(),
                    builder: (context, snapshot) => snapshot.hasData
                        ? Image.memory(
                            snapshot.data!,
                            width: 92,
                            height: 92,
                            fit: BoxFit.cover,
                          )
                        : Container(
                            color: _pageBackground,
                            child: Center(
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: activeColor,
                              ),
                            ),
                          ),
                  )
                : RetroProductImage(
                    imageUrl: entry.url ?? '',
                    title: vm.title,
                    productId: index + 1,
                    fit: BoxFit.cover,
                  ),
          ),
        ),
        Positioned(
          top: 4,
          right: 4,
          child: InkWell(
            onTap: () => _removeOrderedPhoto(vm, index),
            child: const CircleAvatar(
              radius: 10,
              backgroundColor: Colors.black54,
              child: Icon(Icons.close, size: 12, color: Colors.white),
            ),
          ),
        ),
        Positioned(
          bottom: 0,
          left: 0,
          right: 0,
          child: Container(
            decoration: BoxDecoration(
              color: isPrimary
                  ? activeColor.withValues(alpha: 0.94)
                  : Colors.black.withValues(alpha: 0.56),
              borderRadius: const BorderRadius.vertical(
                bottom: Radius.circular(10.5),
              ),
            ),
            padding: const EdgeInsets.symmetric(vertical: 3, horizontal: 4),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                if (!isPrimary) ...[
                  const Icon(
                    Icons.drag_indicator_rounded,
                    size: 11,
                    color: Colors.white70,
                  ),
                  const SizedBox(width: 2),
                ],
                Text(
                  isPrimary ? 'Ảnh bìa' : 'Ảnh ${index + 1}',
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 10,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildBasicInfoSection(
    SellerProductFormViewModel vm,
    bool isAuction,
  ) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _sectionCardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Thông tin chi tiết sản phẩm',
            style: AppTypography.headingSmall.copyWith(
              fontSize: 15.5,
              color: _textPrimary,
            ),
          ),
          const SizedBox(height: 14),

          // Title
          KeyedSubtree(
            key: _titleFieldKey,
            child: _buildLabeledField(
              label: 'Tên sản phẩm *',
              child: TextFormField(
                controller: _titleController,
                decoration: _editorialInputDecoration(
                  hintText: 'VD: Áo khoác da Bomber Vintage thập niên 90s',
                ),
                validator: (v) {
                  if (v == null || v.trim().length < 5) {
                    return 'Tên sản phẩm phải có ít nhất 5 ký tự';
                  }
                  return null;
                },
                onChanged: (v) => vm.title = v.trim(),
              ),
            ),
          ),
          const SizedBox(height: 14),

          _buildLabeledField(
            label: 'Mô tả sản phẩm',
            child: TextFormField(
              controller: _descriptionController,
              maxLines: 4,
              maxLength: 5000,
              decoration: _editorialInputDecoration(
                hintText:
                    'Chất liệu, số đo, kiểu dáng, nguồn gốc, cách phối...',
              ),
              onChanged: (value) => vm.description = value,
            ),
          ),
          const SizedBox(height: 12),

          // Category Dropdown — active categories from taxonomy API with offline demo fallback.
          KeyedSubtree(
            key: _categoryFieldKey,
            child: _buildLabeledField(
              label: 'Danh mục *',
              child: Builder(
              builder: (context) {
                final taxonomyVm = ref.watch(catalogSearchViewModelProvider);
                final taxonomy = taxonomyVm.taxonomy;
                final apiCategories = taxonomy == null
                    ? <CategoryModel>[]
                    : _flattenCategories(taxonomy.categories);
                final categories = apiCategories.isNotEmpty
                    ? apiCategories
                    : (!taxonomyVm.isLoadingTaxonomy
                        ? RetroDemoMarketplaceStore.fallbackCategories
                        : <CategoryModel>[]);
                final selectedCategoryId = vm.categoryId;
                final hasSelectedCategory = categories.any(
                  (category) => category.id == selectedCategoryId,
                );
                return DropdownButtonFormField<int>(
                  value: hasSelectedCategory ? selectedCategoryId : null,
                  isExpanded: true,
                  decoration: _editorialInputDecoration(
                    prefixIcon: const Icon(Icons.category_outlined),
                    helperText: taxonomyVm.isLoadingTaxonomy
                        ? 'Đang tải danh mục...'
                        : null,
                    suffixIcon: taxonomyVm.taxonomyError != null
                        ? IconButton(
                            tooltip: 'Thử tải lại',
                            icon: const Icon(Icons.refresh),
                            onPressed: () {
                              _loadTaxonomy(forceRefresh: true);
                            },
                          )
                        : null,
                  ),
                  hint: Text(
                    taxonomyVm.isLoadingTaxonomy
                        ? 'Đang tải danh mục...'
                        : 'Chọn danh mục sản phẩm',
                  ),
                  items: categories.map((category) {
                    final parent = category.parentId == null
                        ? null
                        : taxonomy?.categories
                            .where((root) => root.id == category.parentId)
                            .firstOrNull;
                    return DropdownMenuItem<int>(
                      value: category.id,
                      child: Text(
                        parent == null
                            ? category.name
                            : '${parent.name} › ${category.name}',
                        overflow: TextOverflow.ellipsis,
                      ),
                    );
                  }).toList(),
                  onChanged: taxonomyVm.isLoadingTaxonomy || categories.isEmpty
                      ? null
                      : (categoryId) {
                          if (categoryId == null) return;
                          final category = categories.firstWhere(
                            (item) => item.id == categoryId,
                          );
                          vm.setCategory(category.id, category.name);
                        },
                  validator: (value) {
                    if (value == null) {
                      return 'Vui lòng chọn danh mục sản phẩm';
                    }
                    return null;
                  },
                );
              },
              ),
            ),
          ),
          const SizedBox(height: 14),

          // Brand (Mandatory — select existing from taxonomy or type custom name)
          KeyedSubtree(
            key: _brandFieldKey,
            child: _buildLabeledField(
              label: 'Thương hiệu *',
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextFormField(
                    controller: _brandController,
                    decoration: _editorialInputDecoration(
                      hintText:
                          'Chọn thương hiệu có sẵn hoặc tự nhập tên thương hiệu...',
                      prefixIcon: const Icon(Icons.verified_outlined, size: 20),
                      suffixIcon: TextButton.icon(
                        onPressed: () => _openBrandPickerSheet(vm),
                        icon: const Icon(
                          Icons.keyboard_arrow_down_rounded,
                          size: 18,
                        ),
                        label: const Text(
                          'Chọn',
                          style: TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        style: TextButton.styleFrom(
                          foregroundColor: activeColor,
                          padding: const EdgeInsets.symmetric(horizontal: 10),
                        ),
                      ),
                    ),
                    validator: (v) {
                      final trimmed = v?.trim() ?? '';
                      if (trimmed.isEmpty) {
                        return 'Vui lòng chọn thương hiệu có sẵn hoặc nhập tên thương hiệu';
                      }
                      if (trimmed.length < 2) {
                        return 'Tên thương hiệu phải có ít nhất 2 ký tự';
                      }
                      return null;
                    },
                    onChanged: (v) => _syncBrandFromText(vm, v),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'Vui lòng chọn đúng thương hiệu có sẵn hoặc nhập chính xác tên thương hiệu để sản phẩm được phân loại chuẩn và tăng độ tin cậy với người mua.',
                    style: AppTypography.caption.copyWith(
                      fontSize: 11.5,
                      color: _textSecondary,
                      height: 1.38,
                    ),
                  ),
                  if (_brandController.text.trim().isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Row(
                      children: [
                        Icon(
                          vm.brandId != null
                              ? Icons.check_circle_outline_rounded
                              : Icons.add_circle_outline_rounded,
                          size: 14,
                          color: vm.brandId != null
                              ? AppColors.pineDeep
                              : const Color(0xFF9A6700),
                        ),
                        const SizedBox(width: 5),
                        Expanded(
                          child: Text(
                            vm.brandId != null
                                ? 'Đã khớp thương hiệu có sẵn trên izithrift'
                                : 'Thương hiệu mới — hệ thống sẽ tự động lưu khi đăng bài',
                            style: AppTypography.caption.copyWith(
                              fontSize: 11,
                              fontWeight: FontWeight.w600,
                              color: vm.brandId != null
                                  ? AppColors.pineDeep
                                  : const Color(0xFF9A6700),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ],
              ),
            ),
          ),
          const SizedBox(height: 14),

          // Pricing and Quantity based on Listing Type
          KeyedSubtree(
            key: _priceFieldKey,
            child: const SizedBox.shrink(),
          ),
          if (!isAuction) ...[
            _buildLabeledField(
              label: 'Giá bán (VNĐ) *',
              child: TextFormField(
                controller: _priceController,
                keyboardType: TextInputType.number,
                decoration: _editorialInputDecoration(
                  hintText: 'VD: 350000',
                ),
                validator: (v) {
                  final p = double.tryParse(v ?? '');
                  if (p == null || p <= 0) return 'Giá phải > 0';
                  return null;
                },
                onChanged: (v) => vm.price = double.tryParse(v) ?? 0.0,
              ),
            ),
            const SizedBox(height: 14),
            _buildLabeledField(
              label: 'Số lượng *',
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: 46,
                    height: 48,
                    child: OutlinedButton(
                      key: const Key('btn_decrement_quantity'),
                      onPressed: vm.quantity > 1
                          ? () => _updateFixedQuantity(vm, vm.quantity - 1)
                          : null,
                      style: OutlinedButton.styleFrom(
                        padding: EdgeInsets.zero,
                        foregroundColor: _textPrimary,
                        disabledForegroundColor: const Color(0xFF94A3B8),
                        backgroundColor: _pageBackground,
                        side: const BorderSide(color: _inputBorder),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: const Icon(Icons.remove_rounded, size: 20),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: TextFormField(
                      key: const Key('input_quantity'),
                      controller: _quantityController,
                      textAlign: TextAlign.center,
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      decoration: _editorialInputDecoration(
                        hintText: '1',
                      ),
                      validator: (v) {
                        final q = int.tryParse((v ?? '').trim());
                        if (q == null || q < 1) {
                          return 'Số lượng phải là số nguyên >= 1';
                        }
                        return null;
                      },
                      onChanged: (v) {
                        final parsed = int.tryParse(v.trim());
                        if (parsed != null && parsed >= 1) {
                          vm.setQuantity(parsed);
                        } else {
                          vm.quantity = 0;
                        }
                      },
                    ),
                  ),
                  const SizedBox(width: 8),
                  SizedBox(
                    width: 46,
                    height: 48,
                    child: OutlinedButton(
                      key: const Key('btn_increment_quantity'),
                      onPressed: () => _updateFixedQuantity(
                        vm,
                        (int.tryParse(_quantityController.text.trim()) ??
                                vm.quantity) +
                            1,
                      ),
                      style: OutlinedButton.styleFrom(
                        padding: EdgeInsets.zero,
                        foregroundColor: activeColor,
                        backgroundColor: activeLightBg,
                        side: BorderSide(color: _activeSoftBorder),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: const Icon(Icons.add_rounded, size: 20),
                    ),
                  ),
                ],
              ),
            ),
          ] else ...[
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: _buildLabeledField(
                    label: 'Giá khởi điểm (VNĐ) *',
                    child: TextFormField(
                      controller: _startPriceController,
                      keyboardType: TextInputType.number,
                      decoration: _editorialInputDecoration(
                        hintText: 'VD: 100000',
                      ),
                      validator: (v) {
                        final p = double.tryParse(v ?? '');
                        if (p == null || p <= 0) return 'Giá KĐ > 0';
                        return null;
                      },
                      onChanged: (v) {
                        final p = double.tryParse(v) ?? 0.0;
                        vm.startingPrice = p;
                        vm.price = p;
                      },
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _buildLabeledField(
                    label: 'Bước giá tối thiểu *',
                    child: TextFormField(
                      controller: _bidIncrementController,
                      keyboardType: TextInputType.number,
                      decoration: _editorialInputDecoration(
                        hintText: '10000',
                      ),
                      validator: (v) {
                        final inc = double.tryParse(v ?? '');
                        if (inc == null || inc < 1000) return '>= 1,000đ';
                        return null;
                      },
                      onChanged: (v) =>
                          vm.minBidIncrement = double.tryParse(v) ?? 10000.0,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 14),
            _buildLabeledField(
              label: 'Số lượng',
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(
                      horizontal: 14,
                      vertical: 13,
                    ),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: _cardBorder),
                    ),
                    child: const Row(
                      children: [
                        Icon(
                          Icons.lock_outline_rounded,
                          size: 18,
                          color: _textSecondary,
                        ),
                        SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            '1',
                            style: TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                              color: _textPrimary,
                            ),
                          ),
                        ),
                        Text(
                          'Cố định',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: _textSecondary,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 6),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Padding(
                        padding: const EdgeInsets.only(top: 1),
                        child: Icon(
                          Icons.info_outline,
                          size: 15,
                          color: activeColor,
                        ),
                      ),
                      const SizedBox(width: 6),
                      const Expanded(
                        child: Text(
                          'Sản phẩm đấu giá có số lượng là 1',
                          style: TextStyle(
                            fontSize: 12.5,
                            color: _textSecondary,
                            height: 1.35,
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Thời lượng phiên đấu giá',
                  style: TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    color: _textPrimary,
                  ),
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: _auctionDurationPresets.map((duration) {
                    final selected = _selectedAuctionDuration(vm) == duration;
                    return ChoiceChip(
                      label: Text(_auctionDurationLabel(duration)),
                      selected: selected,
                      showCheckmark: false,
                      selectedColor: activeLightBg,
                      backgroundColor: _pageBackground,
                      side: BorderSide(
                        color: selected ? activeColor : _inputBorder,
                      ),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(20),
                      ),
                      labelStyle: TextStyle(
                        color: selected ? activeDarkText : _textSecondary,
                        fontWeight:
                            selected ? FontWeight.w700 : FontWeight.w500,
                        fontSize: 12.5,
                      ),
                      onSelected: (value) {
                        if (!value) return;
                        _setAuctionDuration(vm, duration);
                      },
                    );
                  }).toList(),
                ),
              ],
            ),
            const SizedBox(height: 16),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Thời điểm mở phiên đấu giá',
                  style: TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    color: _textPrimary,
                  ),
                ),
                const SizedBox(height: 8),
                _buildAuctionLaunchModeCard(
                  cardKey: const Key('auction_launch_mode_immediate'),
                  selected: vm.auctionLaunchMode != 'MANUAL',
                  title: 'Đăng ngay sau khi duyệt',
                  description:
                      'Hệ thống tự động mở phiên và đưa lên Trang chủ ngay khi quản trị viên phê duyệt.',
                  onTap: () => vm.setAuctionLaunchMode('IMMEDIATE'),
                ),
                const SizedBox(height: 10),
                _buildAuctionLaunchModeCard(
                  cardKey: const Key('auction_launch_mode_manual'),
                  selected: vm.auctionLaunchMode == 'MANUAL',
                  title: 'Chủ động mở phiên',
                  description:
                      'Lưu sẵn sau khi duyệt, bạn tự bấm mở đấu giá bất cứ lúc nào tại mục Sản phẩm của tôi.',
                  onTap: () => vm.setAuctionLaunchMode('MANUAL'),
                ),
              ],
            ),
          ],
          const SizedBox(height: 14),

          // Free-text color input
          _buildLabeledField(
            label: 'Màu sắc',
            child: TextFormField(
              key: const Key('input_color'),
              controller: _colorController,
              maxLength: 60,
              buildCounter: (
                _, {
                required currentLength,
                required isFocused,
                required maxLength,
              }) =>
                  null,
              decoration: _editorialInputDecoration(
                hintText: 'VD: Xanh rêu phối kem, Kẻ caro đỏ đen, Đen nhám...',
                prefixIcon: const Icon(Icons.palette_outlined, size: 20),
                suffixIcon: _colorController.text.trim().isNotEmpty
                    ? IconButton(
                        tooltip: 'Xóa màu',
                        icon: const Icon(
                          Icons.close_rounded,
                          size: 18,
                          color: _textSecondary,
                        ),
                        onPressed: () {
                          _colorController.clear();
                          vm.setColor(null);
                          setState(() {});
                        },
                      )
                    : null,
              ),
              onChanged: (v) {
                vm.setColor(v);
                setState(() {});
              },
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildAuctionLaunchModeCard({
    required Key cardKey,
    required bool selected,
    required String title,
    required String description,
    required VoidCallback onTap,
  }) {
    return InkWell(
      key: cardKey,
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: selected ? activeLightBg : _pageBackground,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
            color: selected ? activeColor : _inputBorder,
            width: selected ? 1.5 : 1,
          ),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.only(top: 1),
              child: Icon(
                selected
                    ? Icons.radio_button_checked_rounded
                    : Icons.radio_button_off_rounded,
                size: 20,
                color: selected ? activeColor : _textSecondary,
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: TextStyle(
                      fontSize: 13.5,
                      fontWeight: FontWeight.w700,
                      color: selected ? activeDarkText : _textPrimary,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    description,
                    style: const TextStyle(
                      fontSize: 12,
                      color: _textSecondary,
                      height: 1.4,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildConditionAndDefectSection(SellerProductFormViewModel vm) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _sectionCardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  'Tình trạng đồ si & Minh bạch khuyết điểm',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 15.5,
                    color: _textPrimary,
                  ),
                ),
              ),
              const SizedBox(width: 4),
              const Text('🔍'),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            'Chọn 1 trong 5 mức chuẩn mực tình trạng sản phẩm:',
            style: AppTypography.caption.copyWith(color: _textSecondary),
          ),
          const SizedBox(height: 10),

          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: _conditions.map((cond) {
              final isSelected = vm.condition == cond.key;
              return ChoiceChip(
                label: Text(cond.label),
                selected: isSelected,
                showCheckmark: false,
                selectedColor: activeLightBg,
                backgroundColor: _pageBackground,
                side: BorderSide(
                  color: isSelected ? activeColor : _inputBorder,
                ),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(20),
                ),
                labelStyle: TextStyle(
                  color: isSelected ? activeDarkText : _textSecondary,
                  fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
                  fontSize: 12.5,
                ),
                onSelected: (selected) {
                  if (selected) {
                    vm.setCondition(cond.key, percent: cond.percent);
                  }
                },
              );
            }).toList(),
          ),
          const SizedBox(height: 8),
          Text(
            ProductImageResolver.conditionDescription(vm.condition),
            style: AppTypography.caption.copyWith(
              color: activeDarkText,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 14),

          _buildLabeledField(
            label: 'Mô tả khuyết điểm & độ sờn rách (Bắt buộc) *',
            child: TextFormField(
              key: const Key('input_defect_info'),
              controller: _defectController,
              maxLines: 3,
              decoration: _editorialInputDecoration(
                hintText:
                    'VD: Có vết xước nhẹ 2cm ở ve áo trái, khóa kéo đồng trơn tru không lỗi.',
                helperText:
                    'Bắt buộc tối thiểu 5 ký tự để bảo vệ quyền lợi người mua & người bán.',
              ),
              validator: (v) {
                if (v == null || v.trim().length < 5) {
                  return 'Mô tả khuyết điểm là bắt buộc (tối thiểu 5 ký tự).';
                }
                return null;
              },
              onChanged: (v) => vm.defectInfo = v.trim(),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildLocationAndShippingSection(SellerProductFormViewModel vm) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _sectionCardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Khu vực & Giao nhận',
            style: AppTypography.headingSmall.copyWith(
              fontSize: 15.5,
              color: _textPrimary,
            ),
          ),
          const SizedBox(height: 14),
          const Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: 'Khu vực bán ',
                  style: TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w700,
                    color: _textPrimary,
                  ),
                ),
                TextSpan(
                  text: '*',
                  style: TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w700,
                    color: _requiredRed,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 10),
          _buildLabeledField(
            label: 'Tỉnh / Thành phố *',
            child: TextFormField(
              controller: _provinceController,
              readOnly: true,
              onTap: _isLoadingLocations ? null : () => _openProvincePicker(vm),
              decoration: _editorialInputDecoration(
                hintText: 'Chọn Tỉnh / Thành phố',
                prefixIcon: const Icon(Icons.location_city_outlined),
                suffixIcon: _isLoadingLocations
                    ? const Padding(
                        padding: EdgeInsets.all(12),
                        child: SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        ),
                      )
                    : const Icon(Icons.keyboard_arrow_down_rounded),
              ),
              validator: (value) {
                if (value == null || value.trim().isEmpty) {
                  return 'Vui lòng chọn Tỉnh / Thành phố';
                }
                return null;
              },
            ),
          ),
          const SizedBox(height: 12),
          _buildLabeledField(
            label: 'Phường / Xã *',
            child: TextFormField(
              controller: _wardController,
              readOnly: true,
              onTap: _isLoadingLocations ? null : () => _openWardPicker(vm),
              decoration: _editorialInputDecoration(
                hintText: _selectedProvinceId == null
                    ? 'Chọn Tỉnh / Thành phố trước'
                    : 'Chọn Phường / Xã',
                prefixIcon: const Icon(Icons.map_outlined),
                suffixIcon: const Icon(Icons.keyboard_arrow_down_rounded),
              ),
              validator: (value) {
                if (value == null || value.trim().isEmpty) {
                  return 'Vui lòng chọn Phường / Xã';
                }
                return null;
              },
            ),
          ),
          const SizedBox(height: 12),
          _buildLabeledField(
            label: 'Địa chỉ chi tiết *',
            child: TextFormField(
              controller: _streetAddressController,
              decoration: _editorialInputDecoration(
                hintText: 'VD: 123 Nguyễn Huệ',
                prefixIcon: const Icon(Icons.location_on_outlined),
              ),
              validator: (v) {
                if (v == null || v.trim().isEmpty) {
                  return 'Vui lòng nhập địa chỉ chi tiết (số nhà, tên đường)';
                }
                return null;
              },
              onChanged: (_) => _syncLocationToViewModel(vm),
            ),
          ),
          const SizedBox(height: 16),
          _buildLabeledField(
            label: 'Phương thức giao hàng',
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
              decoration: BoxDecoration(
                color: const Color(0xFFF1F5F9),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: _cardBorder),
              ),
              child: Row(
                children: [
                  const Icon(
                    Icons.local_shipping_outlined,
                    size: 20,
                    color: _textSecondary,
                  ),
                  const SizedBox(width: 10),
                  const Expanded(
                    child: Text(
                      _defaultShippingCarrier,
                      style: TextStyle(
                        fontSize: 14.5,
                        fontWeight: FontWeight.w700,
                        color: _textPrimary,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(999),
                      border: Border.all(color: _inputBorder),
                    ),
                    child: const Text(
                      'Mặc định của sàn',
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        color: _textSecondary,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildPreviewCoverMedia({
    required _OrderedPhotoEntry? coverEntry,
    required String title,
  }) {
    if (coverEntry == null) {
      return Container(
        color: const Color(0xFFF1F5F9),
        child: const Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                Icons.image_not_supported_outlined,
                size: 32,
                color: Color(0xFF94A3B8),
              ),
              SizedBox(height: 6),
              Text(
                'Chưa có ảnh sản phẩm',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: _textSecondary,
                ),
              ),
            ],
          ),
        ),
      );
    }

    if (coverEntry.isLocal && coverEntry.file != null) {
      return FutureBuilder<Uint8List>(
        future: coverEntry.file!.readAsBytes(),
        builder: (context, snapshot) {
          if (snapshot.hasData) {
            return Image.memory(
              snapshot.data!,
              width: double.infinity,
              height: double.infinity,
              fit: BoxFit.cover,
            );
          }
          return Container(
            color: const Color(0xFFF1F5F9),
            child: Center(
              child: CircularProgressIndicator(
                strokeWidth: 2,
                color: activeColor,
              ),
            ),
          );
        },
      );
    }

    return RetroProductImage(
      imageUrl: coverEntry.url ?? '',
      title: title,
      productId: 0,
      fit: BoxFit.cover,
    );
  }

  void _showPreviewSheet(SellerProductFormViewModel vm) {
    final orderedPhotos = List<_OrderedPhotoEntry>.from(_syncOrderedPhotos(vm));
    final titleText = _titleController.text.trim();
    final descriptionText = _descriptionController.text.trim();
    final locationText = _composeLocationString();
    final isAuction = vm.listingType == 'AUCTION';
    final previewPrice = isAuction
        ? (double.tryParse(_startPriceController.text.trim()) ?? 0)
        : (double.tryParse(_priceController.text.trim()) ?? 0);

    final bool isEmptyData = orderedPhotos.isEmpty &&
        titleText.isEmpty &&
        descriptionText.isEmpty &&
        previewPrice <= 0;

    final String categoryLabel = vm.categoryName.trim().isNotEmpty
        ? vm.categoryName.trim()
        : 'Chưa chọn danh mục';
    final bool hasCategory = vm.categoryName.trim().isNotEmpty;

    final String conditionLabel = _conditions
            .where((c) => c.key == vm.condition)
            .map((c) => c.label)
            .firstOrNull ??
        vm.condition;

    final bool hasProductPhoto = orderedPhotos.isNotEmpty;
    final bool hasTitle = titleText.isNotEmpty;
    final bool hasPrice = previewPrice > 0;
    final bool canConfirmSubmit = !vm.isSubmitting &&
        vm.isLayer1VerificationComplete &&
        hasProductPhoto &&
        hasTitle &&
        hasPrice;

    final missingItems = <String>[
      if (!hasProductPhoto) 'ảnh sản phẩm',
      if (!hasTitle) 'tên sản phẩm',
      if (!hasPrice) isAuction ? 'giá khởi điểm' : 'giá bán',
      if (!vm.isLayer1VerificationComplete) 'ảnh xác thực & cam kết hàng thật',
    ];

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(
          top: Radius.circular(DesignTokens.radius2xl),
        ),
      ),
      builder: (ctx) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 14, 20, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 36,
                  height: 4,
                  decoration: BoxDecoration(
                    color: _inputBorder,
                    borderRadius: BorderRadius.circular(99),
                  ),
                ),
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Xem trước bài đăng của bạn',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 17,
                        color: _textPrimary,
                      ),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded, color: _textSecondary),
                    visualDensity: VisualDensity.compact,
                    onPressed: () => Navigator.pop(ctx),
                  ),
                ],
              ),
              if (isEmptyData) ...[
                const SizedBox(height: 16),
                Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        width: 64,
                        height: 64,
                        decoration: BoxDecoration(
                          color: activeLightBg,
                          shape: BoxShape.circle,
                        ),
                        child: Icon(
                          Icons.edit_note_rounded,
                          size: 34,
                          color: activeColor,
                        ),
                      ),
                      const SizedBox(height: 14),
                      const Text(
                        'Bạn chưa điền dữ liệu',
                        textAlign: TextAlign.center,
                        style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w700,
                          color: _textPrimary,
                        ),
                      ),
                      const SizedBox(height: 6),
                      const Padding(
                        padding: EdgeInsets.symmetric(horizontal: 12),
                        child: Text(
                          'Hãy thêm ảnh hoặc nhập thông tin sản phẩm để xem trước giao diện hiển thị trên sàn.',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 13,
                            color: _textSecondary,
                            height: 1.45,
                          ),
                        ),
                      ),
                      const SizedBox(height: 20),
                      SizedBox(
                        width: double.infinity,
                        height: 46,
                        child: ElevatedButton(
                          style: ElevatedButton.styleFrom(
                            backgroundColor: activeColor,
                            foregroundColor: Colors.white,
                            elevation: 0,
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(12),
                            ),
                          ),
                          onPressed: () => Navigator.pop(ctx),
                          child: const Text(
                            'Quay lại điền thông tin',
                            style: TextStyle(fontWeight: FontWeight.w700),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ] else ...[
                const SizedBox(height: 10),
                Center(
                  child: Container(
                    width: 248,
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: _cardBorder),
                      boxShadow: const [
                        BoxShadow(
                          color: Color(0x0F0F172A),
                          blurRadius: 14,
                          offset: Offset(0, 6),
                        ),
                      ],
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        ClipRRect(
                          borderRadius: const BorderRadius.vertical(
                            top: Radius.circular(15),
                          ),
                          child: SizedBox(
                            width: double.infinity,
                            height: 196,
                            child: Stack(
                              fit: StackFit.expand,
                              children: [
                                _buildPreviewCoverMedia(
                                  coverEntry: orderedPhotos.isNotEmpty
                                      ? orderedPhotos.first
                                      : null,
                                  title: titleText,
                                ),
                                if (isAuction)
                                  Positioned(
                                    top: 10,
                                    left: 10,
                                    child: Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 8,
                                        vertical: 4,
                                      ),
                                      decoration: BoxDecoration(
                                        color: _auctionPrimary,
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      child: const Text(
                                        'Đấu giá',
                                        style: TextStyle(
                                          color: Colors.white,
                                          fontSize: 11,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ),
                                  ),
                                if (orderedPhotos.length > 1)
                                  Positioned(
                                    bottom: 8,
                                    right: 8,
                                    child: Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 7,
                                        vertical: 3,
                                      ),
                                      decoration: BoxDecoration(
                                        color:
                                            Colors.black.withValues(alpha: 0.6),
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      child: Text(
                                        '1/${orderedPhotos.length}',
                                        style: const TextStyle(
                                          color: Colors.white,
                                          fontSize: 10.5,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        ),
                        Padding(
                          padding: const EdgeInsets.all(12),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      categoryLabel,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: TextStyle(
                                        fontSize: 11,
                                        fontWeight: hasCategory
                                            ? FontWeight.w600
                                            : FontWeight.w500,
                                        fontStyle: hasCategory
                                            ? FontStyle.normal
                                            : FontStyle.italic,
                                        color: hasCategory
                                            ? activeDarkText
                                            : const Color(0xFF94A3B8),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 6),
                                  Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 6,
                                      vertical: 2,
                                    ),
                                    decoration: BoxDecoration(
                                      color: activeLightBg,
                                      borderRadius: BorderRadius.circular(6),
                                    ),
                                    child: Text(
                                      conditionLabel,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: TextStyle(
                                        fontSize: 10,
                                        fontWeight: FontWeight.w700,
                                        color: activeDarkText,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 6),
                              Text(
                                hasTitle
                                    ? titleText
                                    : 'Chưa nhập tên sản phẩm',
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  fontSize: 14,
                                  fontWeight: hasTitle
                                      ? FontWeight.w700
                                      : FontWeight.w500,
                                  fontStyle: hasTitle
                                      ? FontStyle.normal
                                      : FontStyle.italic,
                                  color: hasTitle
                                      ? _textPrimary
                                      : const Color(0xFF94A3B8),
                                  height: 1.3,
                                ),
                              ),
                              const SizedBox(height: 8),
                              if (isAuction)
                                Row(
                                  children: [
                                    Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 6,
                                        vertical: 2,
                                      ),
                                      decoration: BoxDecoration(
                                        color: _auctionLightBg,
                                        borderRadius: BorderRadius.circular(6),
                                        border: Border.all(
                                          color: _auctionSoftBorder,
                                        ),
                                      ),
                                      child: const Text(
                                        'Đấu giá',
                                        style: TextStyle(
                                          fontSize: 10,
                                          fontWeight: FontWeight.w700,
                                          color: _auctionDarkText,
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 6),
                                    Expanded(
                                      child: Text(
                                        hasPrice
                                            ? 'Giá khởi điểm: ${VndFormatter.format(previewPrice)}'
                                            : 'Chưa nhập giá khởi điểm',
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: TextStyle(
                                          fontSize: 13,
                                          fontWeight: hasPrice
                                              ? FontWeight.w800
                                              : FontWeight.w500,
                                          fontStyle: hasPrice
                                              ? FontStyle.normal
                                              : FontStyle.italic,
                                          color: hasPrice
                                              ? _auctionPrimary
                                              : const Color(0xFF94A3B8),
                                        ),
                                      ),
                                    ),
                                  ],
                                )
                              else
                                Text(
                                  hasPrice
                                      ? VndFormatter.format(previewPrice)
                                      : 'Chưa nhập giá',
                                  style: TextStyle(
                                    fontSize: 15,
                                    fontWeight: hasPrice
                                        ? FontWeight.w800
                                        : FontWeight.w500,
                                    fontStyle: hasPrice
                                        ? FontStyle.normal
                                        : FontStyle.italic,
                                    color: hasPrice
                                        ? activeColor
                                        : const Color(0xFF94A3B8),
                                  ),
                                ),
                              const SizedBox(height: 8),
                              Row(
                                children: [
                                  const Icon(
                                    Icons.location_on_outlined,
                                    size: 13,
                                    color: _textSecondary,
                                  ),
                                  const SizedBox(width: 4),
                                  Expanded(
                                    child: Text(
                                      locationText.isNotEmpty
                                          ? locationText
                                          : 'Chưa nhập khu vực bán',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: TextStyle(
                                        fontSize: 11.5,
                                        fontStyle: locationText.isNotEmpty
                                            ? FontStyle.normal
                                            : FontStyle.italic,
                                        color: locationText.isNotEmpty
                                            ? _textSecondary
                                            : const Color(0xFF94A3B8),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: activeLightBg,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(color: _activeSoftBorder),
                  ),
                  child: Row(
                    children: [
                      const StatusPillBadge(
                        status: 'PENDING_REVIEW',
                        isCompact: true,
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Khi gửi, bài đăng sẽ chuyển vào hàng đợi duyệt của quản trị viên.',
                          style: AppTypography.caption.copyWith(
                            color: activeDarkText,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                if (!canConfirmSubmit && missingItems.isNotEmpty) ...[
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Padding(
                        padding: EdgeInsets.only(top: 1),
                        child: Icon(
                          Icons.info_outline_rounded,
                          size: 14,
                          color: AppColors.priceCrimson,
                        ),
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          'Còn thiếu ${missingItems.join(', ')} để gửi phê duyệt.',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.priceCrimson,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                ],
                SizedBox(
                  width: double.infinity,
                  height: 48,
                  child: ElevatedButton(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: activeColor,
                      foregroundColor: Colors.white,
                      disabledBackgroundColor: _cardBorder,
                      disabledForegroundColor: const Color(0xFF94A3B8),
                      elevation: 0,
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    onPressed: canConfirmSubmit
                        ? () {
                            Navigator.pop(ctx);
                            _submitForm(vm, submitForReview: true);
                          }
                        : null,
                    child: const Text(
                      'Xác nhận gửi phê duyệt',
                      style: TextStyle(fontWeight: FontWeight.w700),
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

  Widget _buildBottomActionBar(SellerProductFormViewModel vm) {
    final bool canSubmitForReview =
        !vm.isSubmitting && vm.isLayer1VerificationComplete;

    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(top: BorderSide(color: _cardBorder, width: 1)),
      ),
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(
              margin: const EdgeInsets.only(bottom: 10),
              padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 8),
              decoration: BoxDecoration(
                color: activeLightBg,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: _activeSoftBorder),
              ),
              child: Row(
                children: [
                  Icon(
                    Icons.verified_user_outlined,
                    size: 16,
                    color: activeDarkText,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Bài đăng sẽ được đội ngũ izithrift kiểm tra nhanh trước khi hiển thị công khai.',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: activeDarkText,
                        height: 1.35,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (!vm.isLayer1VerificationComplete)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Row(
                  children: [
                    const Icon(
                      Icons.info_outline_rounded,
                      size: 14,
                      color: AppColors.priceCrimson,
                    ),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        'Vui lòng tải đủ 2 ảnh xác thực bắt buộc và tích cam kết hàng thật để mở khóa đăng bán.',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.priceCrimson,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            Row(
              children: [
                Expanded(
                  child: SizedBox(
                    height: 48,
                    child: OutlinedButton(
                      key: const Key('btn_save_draft'),
                      onPressed: vm.isSubmitting
                          ? null
                          : () => _submitForm(vm, submitForReview: false),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: const Color(0xFF334155),
                        side: const BorderSide(color: _inputBorder, width: 1),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: const Text(
                        'Lưu bản nháp',
                        style: TextStyle(fontWeight: FontWeight.w700),
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  flex: 2,
                  child: SizedBox(
                    height: 48,
                    child: ElevatedButton(
                      key: const Key('btn_submit_for_review'),
                      onPressed: vm.isSubmitting
                          ? null
                          : () => _submitForm(vm, submitForReview: true),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: canSubmitForReview
                            ? activeColor
                            : activeColor.withValues(alpha: 0.78),
                        foregroundColor: Colors.white,
                        disabledBackgroundColor: _cardBorder,
                        disabledForegroundColor: const Color(0xFF94A3B8),
                        elevation: 0,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: vm.isSubmitting
                          ? const SizedBox(
                              width: 20,
                              height: 20,
                              child: CircularProgressIndicator(
                                color: Colors.white,
                                strokeWidth: 2,
                              ),
                            )
                          : const Text(
                              'Gửi phê duyệt ngay',
                              style: TextStyle(
                                fontWeight: FontWeight.w700,
                                color: Colors.white,
                              ),
                            ),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  void _scrollToSection(GlobalKey targetKey) {
    final targetContext = targetKey.currentContext;
    if (targetContext == null) return;
    Scrollable.ensureVisible(
      targetContext,
      duration: const Duration(milliseconds: 350),
      curve: Curves.easeOutCubic,
      alignment: 0.14,
    );
  }

  void _showValidationSnackBar(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          backgroundColor: AppColors.priceCrimson,
          behavior: SnackBarBehavior.floating,
          duration: const Duration(seconds: 4),
          content: Text(message),
        ),
      );
  }

  ({String message, GlobalKey targetKey})? _findFirstValidationError(
    SellerProductFormViewModel vm, {
    required bool submitForReview,
  }) {
    if (submitForReview) {
      if (vm.imageFiles.isEmpty && vm.imageUrls.isEmpty) {
        return (
          message:
              'Vui lòng tải lên ít nhất 1 ảnh sản phẩm trước khi gửi phê duyệt.',
          targetKey: _mediaSectionKey,
        );
      }
      if (!vm.hasLabelImage) {
        return (
          message:
              'Vui lòng tải lên ảnh tem, mác hoặc chi tiết nhận diện sản phẩm.',
          targetKey: _mediaSectionKey,
        );
      }
      if (!vm.hasVerificationImage) {
        return (
          message:
              'Vui lòng tải lên ảnh định danh đặt cạnh giấy viết tay tên shop và ngày đăng.',
          targetKey: _mediaSectionKey,
        );
      }
    }

    if (vm.title.trim().length < 5) {
      return (
        message: 'Tên sản phẩm phải có ít nhất 5 ký tự.',
        targetKey: _titleFieldKey,
      );
    }

    if (vm.categoryId <= 0) {
      return (
        message: 'Vui lòng chọn danh mục sản phẩm.',
        targetKey: _categoryFieldKey,
      );
    }

    final trimmedBrand = _brandController.text.trim();
    if ((vm.brandId == null || vm.brandId! <= 0) && trimmedBrand.length < 2) {
      return (
        message:
            'Vui lòng chọn thương hiệu có sẵn hoặc nhập tên thương hiệu (ít nhất 2 ký tự).',
        targetKey: _brandFieldKey,
      );
    }

    if (vm.listingType == 'AUCTION') {
      if (vm.startingPrice == null || vm.startingPrice! <= 0) {
        return (
          message: 'Vui lòng nhập giá khởi điểm hợp lệ (> 0 VNĐ).',
          targetKey: _priceFieldKey,
        );
      }
      if (vm.minBidIncrement == null || vm.minBidIncrement! <= 0) {
        return (
          message: 'Vui lòng nhập bước giá tối thiểu hợp lệ (> 0 VNĐ).',
          targetKey: _priceFieldKey,
        );
      }
    } else {
      if (vm.price <= 0) {
        return (
          message: 'Vui lòng nhập giá bán sản phẩm lớn hơn 0 VNĐ.',
          targetKey: _priceFieldKey,
        );
      }
      if (vm.quantity < 1) {
        return (
          message: 'Số lượng sản phẩm phải lớn hơn hoặc bằng 1.',
          targetKey: _priceFieldKey,
        );
      }
    }

    if (vm.defectInfo.trim().length < 5) {
      return (
        message: 'Mô tả khuyết điểm là bắt buộc và phải có ít nhất 5 ký tự.',
        targetKey: _defectSectionKey,
      );
    }

    if ((_selectedProvince == null || _selectedProvince!.trim().isEmpty) ||
        (_selectedWard == null || _selectedWard!.trim().isEmpty) ||
        _streetAddressController.text.trim().isEmpty) {
      return (
        message:
            'Vui lòng chọn đầy đủ Tỉnh/Thành phố, Phường/Xã và nhập địa chỉ chi tiết.',
        targetKey: _locationSectionKey,
      );
    }

    if (submitForReview && !vm.authenticityCommitted) {
      return (
        message: 'Vui lòng tích cam kết hàng thật trước khi gửi phê duyệt.',
        targetKey: _authenticitySectionKey,
      );
    }

    return null;
  }

  Future<void> _submitForm(
    SellerProductFormViewModel vm, {
    required bool submitForReview,
  }) async {
    if (!_hasAttemptedSubmit) {
      setState(() => _hasAttemptedSubmit = true);
    }

    vm.title = _titleController.text.trim();
    vm.description = _descriptionController.text.trim();
    _syncBrandFromText(vm, _brandController.text);
    vm.setColor(_colorController.text);
    vm.defectInfo = _defectController.text.trim();
    vm.setLocation(_composeLocationString());
    vm.setShippingNote(_defaultShippingCarrier);
    final selectedConditionOption = _conditions
        .where((c) => c.key == vm.condition)
        .firstOrNull;
    if (selectedConditionOption != null) {
      vm.conditionPercent = selectedConditionOption.percent;
    }
    if (vm.listingType == 'AUCTION') {
      final startPrice =
          double.tryParse(_startPriceController.text.trim()) ?? 0.0;
      vm.startingPrice = startPrice;
      vm.price = startPrice;
      vm.quantity = 1;
      vm.minBidIncrement =
          double.tryParse(_bidIncrementController.text.trim()) ?? 10000.0;
      final now = DateTime.now();
      final duration = _selectedAuctionDuration(vm);
      vm.auctionDurationMinutes = duration.inMinutes;
      vm.auctionStartsAt = now;
      vm.auctionEndsAt = now.add(duration);
    } else {
      vm.price = double.tryParse(_priceController.text.trim()) ?? 0.0;
      vm.quantity = int.tryParse(_quantityController.text.trim()) ?? 0;
    }

    // Always run Form validation for BOTH "Lưu bản nháp" and "Gửi phê duyệt ngay"
    // so inline errors update/clear consistently.
    final formValid = _formKey.currentState?.validate() ?? false;
    final firstError = _findFirstValidationError(
      vm,
      submitForReview: submitForReview,
    );

    if (firstError != null) {
      _scrollToSection(firstError.targetKey);
      _showValidationSnackBar(firstError.message);
      return;
    }

    if (!formValid) {
      _scrollToSection(_titleFieldKey);
      _showValidationSnackBar(
        'Vui lòng kiểm tra lại các trường đang báo đỏ trên biểu mẫu.',
      );
      return;
    }

    final res = await vm.submit(submitForReview: submitForReview);
    if (!mounted) return;

    if (res != null) {
      if (submitForReview) {
        await _showPendingModerationDialog(res);
      } else {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              backgroundColor: AppColors.pineDeep,
              behavior: SnackBarBehavior.floating,
              content: Text('Đã lưu bản nháp "${res.title}".'),
            ),
          );
        context.pushReplacement(AppRoutes.sellerListingsPath('DRAFT'));
      }
    } else {
      final errorMessage = vm.state.maybeWhen(
        error: (err, _) => err,
        orElse: () => 'Lỗi khi lưu sản phẩm. Vui lòng thử lại.',
      );
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            backgroundColor: AppColors.priceCrimson,
            behavior: SnackBarBehavior.floating,
            duration: const Duration(seconds: 5),
            content: Text(errorMessage),
          ),
        );
    }
  }

  Future<void> _showPendingModerationDialog(SellerProductItemModel item) async {
    await showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
          side: const BorderSide(color: AppColors.borderWarm),
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 60,
              height: 60,
              decoration: BoxDecoration(
                color: AppColors.creamBadgeBg,
                shape: BoxShape.circle,
                border: Border.all(color: AppColors.creamBadgeBorder),
              ),
              child: const Icon(
                Icons.hourglass_top_rounded,
                size: 30,
                color: AppColors.pineDeep,
              ),
            ),
            const SizedBox(height: 14),
            Text(
              'Đã gửi bài đăng thành công',
              textAlign: TextAlign.center,
              style: AppTypography.headingSmall.copyWith(fontSize: 17.5),
            ),
            const SizedBox(height: 8),
            const StatusPillBadge(status: 'PENDING_REVIEW'),
            const SizedBox(height: 10),
            Text(
              'Đã gửi bài đăng. Bài đăng của bạn đang chờ duyệt.',
              textAlign: TextAlign.center,
              style: AppTypography.bodyMedium.copyWith(
                fontWeight: FontWeight.w700,
                color: AppColors.textCharcoal,
              ),
            ),
            const SizedBox(height: 6),
            Text(
              '"${item.title}" (${VndFormatter.format(item.price)}) sẽ tự động hiển thị trên sàn ngay sau khi quản trị viên phê duyệt.',
              textAlign: TextAlign.center,
              style: AppTypography.caption.copyWith(
                color: AppColors.textMuted,
                height: 1.4,
              ),
            ),
          ],
        ),
        actions: [
          SizedBox(
            width: double.infinity,
            child: ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: activeColor,
                foregroundColor: Colors.white,
                elevation: 0,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12),
                ),
                padding: const EdgeInsets.symmetric(vertical: 12),
              ),
              onPressed: () {
                Navigator.of(ctx).pop();
                context.pushReplacement(
                  AppRoutes.sellerListingsPath('PENDING_REVIEW'),
                );
              },
              child: const Text(
                'Xem danh sách chờ duyệt',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ConditionOption {
  final String key;
  final String label;
  final int percent;

  const _ConditionOption(this.key, this.label, this.percent);
}

class _OrderedPhotoEntry {
  final String keyId;
  final String? url;
  final XFile? file;

  const _OrderedPhotoEntry({
    required this.keyId,
    this.url,
    this.file,
  });

  bool get isLocal => file != null;
}

class _BrandPickerBottomSheet extends StatefulWidget {
  final List<BrandModel> brands;
  final int? selectedBrandId;
  final String initialQuery;

  const _BrandPickerBottomSheet({
    required this.brands,
    this.selectedBrandId,
    this.initialQuery = '',
  });

  @override
  State<_BrandPickerBottomSheet> createState() =>
      _BrandPickerBottomSheetState();
}

class _BrandPickerBottomSheetState extends State<_BrandPickerBottomSheet> {
  late final TextEditingController _searchController;
  late List<BrandModel> _filtered;
  String _rawQuery = '';

  @override
  void initState() {
    super.initState();
    _rawQuery = widget.initialQuery.trim();
    _searchController = TextEditingController(text: _rawQuery);
    _filtered = _filterBrands(_rawQuery);
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  List<BrandModel> _filterBrands(String query) {
    final normalized = VnLocationService.normalizeVietnamese(query);
    if (normalized.isEmpty) return widget.brands;
    return widget.brands.where((brand) {
      final key = VnLocationService.normalizeVietnamese(brand.name);
      return VnLocationService.matchesNormalizedQuery(key, normalized);
    }).toList(growable: false);
  }

  bool get _hasExactMatch {
    final normalized = VnLocationService.normalizeVietnamese(_rawQuery);
    if (normalized.isEmpty) return false;
    return widget.brands.any(
      (b) => VnLocationService.normalizeVietnamese(b.name) == normalized,
    );
  }

  @override
  Widget build(BuildContext context) {
    final mediaQuery = MediaQuery.of(context);
    final trimmedQuery = _rawQuery.trim();
    final canUseCustomBrand = trimmedQuery.length >= 2 && !_hasExactMatch;

    return Padding(
      padding: EdgeInsets.only(bottom: mediaQuery.viewInsets.bottom),
      child: Container(
        constraints: BoxConstraints(maxHeight: mediaQuery.size.height * 0.8),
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
                          'Chọn hoặc nhập Thương hiệu',
                          style: AppTypography.headingSmall.copyWith(
                            fontSize: 16.5,
                            color: AppColors.textCharcoal,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'Chọn thương hiệu có sẵn hoặc gõ tên thương hiệu mới',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.textMuted,
                          ),
                        ),
                      ],
                    ),
                  ),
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
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
              child: TextField(
                controller: _searchController,
                textInputAction: TextInputAction.search,
                onChanged: (value) {
                  setState(() {
                    _rawQuery = value;
                    _filtered = _filterBrands(value);
                  });
                },
                decoration: InputDecoration(
                  hintText: 'Tìm thương hiệu (vd: Casio, Levi\'s, Coach...)',
                  hintStyle: const TextStyle(
                    fontSize: 14,
                    color: AppColors.textMuted,
                  ),
                  prefixIcon: const Icon(
                    Icons.search_rounded,
                    size: 20,
                    color: AppColors.textMuted,
                  ),
                  suffixIcon: _rawQuery.isNotEmpty
                      ? IconButton(
                          tooltip: 'Xóa',
                          onPressed: () {
                            _searchController.clear();
                            setState(() {
                              _rawQuery = '';
                              _filtered = widget.brands;
                            });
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
            if (canUseCustomBrand)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                child: Material(
                  color: AppColors.creamBadgeBg,
                  borderRadius: BorderRadius.circular(12),
                  child: InkWell(
                    borderRadius: BorderRadius.circular(12),
                    onTap: () => Navigator.of(context).pop(
                      (id: null, name: trimmedQuery),
                    ),
                    child: Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 11,
                      ),
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: AppColors.creamBadgeBorder),
                      ),
                      child: Row(
                        children: [
                          const Icon(
                            Icons.add_circle_outline_rounded,
                            size: 18,
                            color: AppColors.pineDeep,
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Dùng tên thương hiệu mới: "$trimmedQuery"',
                              style: AppTypography.bodySmall.copyWith(
                                color: AppColors.pineDeep,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                          const Icon(
                            Icons.chevron_right_rounded,
                            size: 18,
                            color: AppColors.pineDeep,
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            const Divider(height: 1, color: AppColors.borderWarm),
            Flexible(
              child: _filtered.isEmpty
                  ? Padding(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 24,
                        vertical: 28,
                      ),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            Icons.storefront_outlined,
                            size: 34,
                            color: AppColors.textMuted,
                          ),
                          const SizedBox(height: 8),
                          Text(
                            'Chưa có thương hiệu này trong danh sách gợi ý',
                            textAlign: TextAlign.center,
                            style: AppTypography.bodyMedium.copyWith(
                              fontWeight: FontWeight.w600,
                              color: AppColors.textCharcoal,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            trimmedQuery.length >= 2
                                ? 'Bấm nút phía trên để dùng tên "$trimmedQuery" làm thương hiệu mới.'
                                : 'Nhập ít nhất 2 ký tự để thêm thương hiệu mới.',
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
                      itemCount: _filtered.length,
                      separatorBuilder: (_, __) => const Divider(
                        height: 1,
                        indent: 16,
                        endIndent: 16,
                        color: AppColors.borderWarm,
                      ),
                      itemBuilder: (context, index) {
                        final brand = _filtered[index];
                        final isSelected = widget.selectedBrandId == brand.id;
                        return InkWell(
                          onTap: () => Navigator.of(context).pop(
                            (id: brand.id, name: brand.name),
                          ),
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
                                    brand.name,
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
