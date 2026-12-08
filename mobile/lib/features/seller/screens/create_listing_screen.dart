import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/retro_product_card.dart';
import '../../../core/widgets/retro_product_image.dart';
import '../../../core/widgets/status_pill_badge.dart';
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

  late TextEditingController _titleController;
  late TextEditingController _descriptionController;
  late TextEditingController _priceController;
  late TextEditingController _quantityController;
  late TextEditingController _defectController;
  late TextEditingController _brandController;
  late TextEditingController _locationController;
  late TextEditingController _shippingController;
  late TextEditingController _startPriceController;
  late TextEditingController _bidIncrementController;

  final List<_OrderedPhotoEntry> _orderedPhotos = [];
  int _photoKeyCounter = 0;

  static const List<Duration> _auctionDurationPresets = [
    Duration(minutes: 15),
    Duration(hours: 1),
    Duration(hours: 24),
    Duration(days: 3),
  ];

  static const List<_ConditionOption> _conditions = [
    _ConditionOption('NEW_WITH_TAGS', 'Mới còn tag (100%)'),
    _ConditionOption('LIKE_NEW', 'Như mới (95%)'),
    _ConditionOption('GOOD', 'Tốt (85%)'),
    _ConditionOption('FAIR', 'Khá (70%)'),
    _ConditionOption('VINTAGE_WORN', 'Dấu ấn vintage (60%)'),
  ];

  String _auctionDurationLabel(Duration duration) {
    if (duration == const Duration(minutes: 15)) return '15 phút (Demo)';
    if (duration == const Duration(hours: 1)) return '1 giờ';
    if (duration == const Duration(hours: 24)) return '24 giờ';
    if (duration == const Duration(days: 3)) return '3 ngày';
    return '${duration.inMinutes} phút';
  }

  Duration _selectedAuctionDuration(SellerProductFormViewModel vm) {
    final startsAt = vm.auctionStartsAt;
    final endsAt = vm.auctionEndsAt;

    if (startsAt != null && endsAt != null) {
      final currentDuration = endsAt.difference(startsAt);
      for (final preset in _auctionDurationPresets) {
        if (currentDuration == preset) return preset;
      }
    }
    return const Duration(minutes: 15);
  }

  void _setAuctionDuration(SellerProductFormViewModel vm, Duration duration) {
    final now = DateTime.now();
    setState(() {
      vm.auctionStartsAt = now;
      vm.auctionEndsAt = now.add(duration);
    });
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

  Future<void> _capturePhotoFromCamera(SellerProductFormViewModel vm) async {
    if (_remainingLocalPhotoSlots(vm) <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Bạn đã đạt giới hạn tối đa ảnh cho bài đăng này.'),
        ),
      );
      return;
    }
    try {
      final captured = await ImagePicker().pickImage(
        source: ImageSource.camera,
        imageQuality: 85,
      );
      if (!mounted || captured == null) return;
      vm.addImageFiles([captured]);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Không thể mở máy ảnh: $e')),
        );
      }
    }
  }

  Future<void> _pickImageFromGallery(SellerProductFormViewModel vm) async {
    if (_remainingLocalPhotoSlots(vm) <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Bạn đã đạt giới hạn tối đa ảnh cho bài đăng này.'),
        ),
      );
      return;
    }
    try {
      final picked = await ImagePicker().pickImage(
        source: ImageSource.gallery,
        imageQuality: 85,
      );
      if (!mounted || picked == null) return;
      vm.addImageFiles([picked]);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Không thể chọn ảnh từ thư viện: $e')),
        );
      }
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

  Future<void> _pickSingleVerificationImage({
    required ValueChanged<XFile> onPicked,
  }) async {
    try {
      final picked = await ImagePicker().pickImage(
        source: ImageSource.gallery,
        imageQuality: 85,
      );
      if (!mounted || picked == null) return;
      onPicked(picked);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('Không thể chọn ảnh: $e')));
      }
    }
  }

  void _promptSingleImageUrl({
    required String dialogTitle,
    required ValueChanged<String> onConfirm,
  }) {
    final urlController = TextEditingController();
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: Colors.white,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: _cardBorder),
        ),
        title: Text(
          dialogTitle,
          style: AppTypography.headingSmall.copyWith(
            fontSize: 16.5,
            color: _textPrimary,
          ),
        ),
        content: TextField(
          controller: urlController,
          decoration: _editorialInputDecoration(
            hintText: 'https://...',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            style: TextButton.styleFrom(foregroundColor: _textSecondary),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: _brandGreen,
              foregroundColor: Colors.white,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(10),
              ),
              elevation: 0,
            ),
            onPressed: () {
              final text = urlController.text.trim();
              if (text.isNotEmpty) {
                onConfirm(text);
              }
              Navigator.pop(ctx);
            },
            child: const Text('Lưu ảnh'),
          ),
        ],
      ),
    ).whenComplete(urlController.dispose);
  }

  @override
  void initState() {
    super.initState();
    _titleController = TextEditingController();
    _descriptionController = TextEditingController();
    _priceController = TextEditingController();
    _quantityController = TextEditingController(text: '1');
    _defectController = TextEditingController();
    _brandController = TextEditingController();
    _locationController = TextEditingController(text: 'Quận 1, TP. Hồ Chí Minh');
    _shippingController = TextEditingController(
      text: 'Giao hàng toàn quốc • Cho kiểm tra trước khi nhận',
    );
    _startPriceController = TextEditingController();
    _bidIncrementController = TextEditingController(text: '10000');

    WidgetsBinding.instance.addPostFrameCallback((_) {
      final vm = ref.read(sellerProductFormViewModelProvider);
      final initialType =
          widget.initialTab.trim().toLowerCase() == 'auction'
              ? 'AUCTION'
              : 'FIXED_PRICE';
      vm.initForCreate(initialListingType: initialType);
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
    _defectController.dispose();
    _brandController.dispose();
    _locationController.dispose();
    _shippingController.dispose();
    _startPriceController.dispose();
    _bidIncrementController.dispose();
    super.dispose();
  }

  static const Color _pageBackground = Color(0xFFF8FAFC);
  static const Color _brandGreen = Color(0xFF148F68);
  static const Color _brandGreenSoft = Color(0xFFECFDF5);
  static const Color _brandGreenDark = Color(0xFF065F46);
  static const Color _cardBorder = Color(0xFFE2E8F0);
  static const Color _inputBorder = Color(0xFFCBD5E1);
  static const Color _textSecondary = Color(0xFF475569);
  static const Color _textPrimary = Color(0xFF1E293B);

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
        borderSide: const BorderSide(color: _brandGreen, width: 1.5),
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
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: const TextStyle(
            fontSize: 14,
            fontWeight: FontWeight.w600,
            color: Color(0xFF1E293B),
            height: 1.3,
          ),
        ),
        const SizedBox(height: 6),
        child,
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerProductFormViewModelProvider);
    final isAuction = vm.listingType == 'AUCTION';

    return Scaffold(
      backgroundColor: _pageBackground,
      appBar: AppBar(
        backgroundColor: _pageBackground,
        elevation: 0,
        scrolledUnderElevation: 0,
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
              foregroundColor: _brandGreen,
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
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // 1. Listing Type Toggle (Fixed Price vs Auction)
                _buildListingTypeSelector(vm),
                const SizedBox(height: 16),

                // 2. Photo Upload Section (Up to 10 photos + Cover Selection)
                _buildPhotosSection(vm),
                const SizedBox(height: 16),

                // 2b. Layer 1 Mandatory Verification Photos (Label + Anti-Stock Identity Photo)
                _buildVerificationPhotosSection(vm),
                const SizedBox(height: 16),

                // 3. Basic Information Card
                _buildBasicInfoSection(vm, isAuction),
                const SizedBox(height: 16),

                // 4. Condition & Defect Info
                _buildConditionAndDefectSection(vm),
                const SizedBox(height: 16),

                // 5. Location & Shipping Options
                _buildLocationAndShippingSection(vm),
                const SizedBox(height: 16),

                // 6. Mandatory Authenticity Commitment Checkbox
                _buildAuthenticityCommitmentSection(vm),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildPhotoGuidanceBox() {
    const items = [
      'Ảnh toàn cảnh mặt trước và mặt sau sản phẩm.',
      'Ảnh cận cảnh tem, nhãn mác hoặc chi tiết nhận diện.',
      'Ảnh chụp rõ vết xước/khuyết điểm (nếu có).',
      'Ảnh định danh chụp sản phẩm cùng mảnh giấy ghi tên shop và ngày đăng.',
    ];

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: _pageBackground,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: _cardBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(
                Icons.fact_check_outlined,
                size: 16,
                color: _brandGreenDark,
              ),
              SizedBox(width: 6),
              Expanded(
                child: Text(
                  'Danh sách ảnh cần chụp rõ để được duyệt nhanh:',
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                    color: _textPrimary,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          for (int i = 0; i < items.length; i++) ...[
            if (i > 0) const SizedBox(height: 6),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Padding(
                  padding: EdgeInsets.only(top: 1),
                  child: Icon(
                    Icons.check_circle_outline_rounded,
                    size: 15,
                    color: _brandGreen,
                  ),
                ),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(
                    items[i],
                    style: const TextStyle(
                      fontSize: 12.5,
                      color: _textSecondary,
                      height: 1.35,
                    ),
                  ),
                ),
              ],
            ),
          ],
        ],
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
                    vm.setListingType('FIXED_PRICE');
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
                      color: isFixed ? _brandGreen : Colors.transparent,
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
                    vm.setListingType('AUCTION');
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
                      _setAuctionDuration(vm, const Duration(minutes: 15));
                    }
                  },
                  borderRadius: BorderRadius.circular(10),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 180),
                    padding: const EdgeInsets.symmetric(vertical: 11),
                    decoration: BoxDecoration(
                      color: isAuction ? _brandGreen : Colors.transparent,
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

  Widget _buildPhotosSection(SellerProductFormViewModel vm) {
    final orderedPhotos = _syncOrderedPhotos(vm);
    final totalPhotos = orderedPhotos.length;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _sectionCardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Expanded(
                child: Text(
                  'Hình ảnh sản phẩm (Tối đa 10 ảnh)',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 15.5,
                    color: _textPrimary,
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                decoration: BoxDecoration(
                  color: _brandGreenSoft,
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
                child: Text(
                  '$totalPhotos/10',
                  style: AppTypography.caption.copyWith(
                    color: _brandGreenDark,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          _buildPhotoGuidanceBox(),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: OutlinedButton.icon(
                    onPressed: () => _capturePhotoFromCamera(vm),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: _brandGreenDark,
                      backgroundColor: _brandGreenSoft,
                      side: const BorderSide(color: _brandGreen, width: 1),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    icon: const Icon(Icons.photo_camera_outlined, size: 18),
                    label: const Text(
                      'Chụp ảnh',
                      style: TextStyle(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: OutlinedButton.icon(
                    onPressed: () => _pickImageFromGallery(vm),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: _textPrimary,
                      backgroundColor: _pageBackground,
                      side: const BorderSide(color: _inputBorder, width: 1),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    icon: const Icon(
                      Icons.photo_library_outlined,
                      size: 18,
                      color: _brandGreen,
                    ),
                    label: const Text(
                      'Tải ảnh lên',
                      style: TextStyle(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
          if (orderedPhotos.isNotEmpty) ...[
            const SizedBox(height: 12),
            const Row(
              children: [
                Icon(
                  Icons.drag_indicator_rounded,
                  size: 15,
                  color: _brandGreen,
                ),
                SizedBox(width: 4),
                Expanded(
                  child: Text(
                    'Kéo ảnh lên đầu tiên để đặt làm Ảnh bìa hiển thị trên bảng tin',
                    style: TextStyle(
                      fontSize: 12,
                      color: _textSecondary,
                      height: 1.35,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            SizedBox(
              height: 108,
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
          ],
          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              OutlinedButton.icon(
                onPressed: () => _openDemoPhotoLibrarySheet(vm),
                style: OutlinedButton.styleFrom(
                  foregroundColor: _brandGreenDark,
                  backgroundColor: _brandGreenSoft,
                  side: const BorderSide(color: Color(0xFFA7F3D0)),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 7,
                  ),
                  shape: const StadiumBorder(),
                ),
                icon: const Icon(Icons.photo_library_outlined, size: 16),
                label: const Text(
                  'Chọn ảnh mẫu Vintage',
                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                ),
              ),
              TextButton.icon(
                onPressed: () => _promptAddImageUrl(vm),
                style: TextButton.styleFrom(
                  foregroundColor: _brandGreen,
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                ),
                icon: const Icon(Icons.link_rounded, size: 17),
                label: const Text(
                  'Thêm ảnh bằng URL',
                  style: TextStyle(fontWeight: FontWeight.w600, fontSize: 12),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildVerificationPhotosSection(SellerProductFormViewModel vm) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _sectionCardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.verified_user_outlined,
                size: 19,
                color: _brandGreen,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Ảnh xác thực sản phẩm (Bắt buộc)',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 15.5,
                    color: _textPrimary,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          _buildVerificationUploadSlot(
            slotKey: const Key('slot_label_verification_image'),
            title: 'Ảnh tem, mác hoặc chi tiết nhận diện (Bắt buộc)',
            description: 'Chụp rõ tag cổ, care tag, đường may hoặc số serial.',
            imageFile: vm.labelImageFile,
            imageUrl: vm.labelImageUrl,
            onPickImage: () => _pickSingleVerificationImage(
              onPicked: vm.setLabelImageFile,
            ),
            onEnterUrl: () => _promptSingleImageUrl(
              dialogTitle: 'URL ảnh tem, mác sản phẩm',
              onConfirm: vm.setLabelImageUrl,
            ),
            onClear: vm.clearLabelImage,
          ),
          const SizedBox(height: 12),
          _buildVerificationUploadSlot(
            slotKey: const Key('slot_identity_verification_image'),
            title: 'Ảnh định danh chống ảnh mạng (Bắt buộc)',
            description:
                'Chụp sản phẩm đặt cạnh mảnh giấy viết tay Tên shop + Ngày đăng.',
            privacyNote:
                'Chỉ hiển thị cho quản trị viên kiểm duyệt, không hiện công khai.',
            imageFile: vm.verificationImageFile,
            imageUrl: vm.verificationImageUrl,
            onPickImage: () => _pickSingleVerificationImage(
              onPicked: vm.setVerificationImageFile,
            ),
            onEnterUrl: () => _promptSingleImageUrl(
              dialogTitle: 'URL ảnh định danh sản phẩm',
              onConfirm: vm.setVerificationImageUrl,
            ),
            onClear: vm.clearVerificationImage,
          ),
        ],
      ),
    );
  }

  Widget _buildVerificationUploadSlot({
    required Key slotKey,
    required String title,
    required String description,
    String? privacyNote,
    required XFile? imageFile,
    required String? imageUrl,
    required VoidCallback onPickImage,
    required VoidCallback onEnterUrl,
    required VoidCallback onClear,
  }) {
    final bool hasImage =
        imageFile != null || (imageUrl != null && imageUrl.trim().isNotEmpty);

    return Container(
      key: slotKey,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: _pageBackground,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(
          color: hasImage
              ? _brandGreen.withValues(alpha: 0.45)
              : _cardBorder,
        ),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          GestureDetector(
            onTap: onPickImage,
            child: Stack(
              children: [
                Container(
                  width: 82,
                  height: 82,
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(
                      color: hasImage
                          ? _brandGreen
                          : _inputBorder,
                    ),
                  ),
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(11),
                    child: imageFile != null
                        ? FutureBuilder<Uint8List>(
                            future: imageFile.readAsBytes(),
                            builder: (context, snap) => snap.hasData
                                ? Image.memory(
                                    snap.data!,
                                    width: 82,
                                    height: 82,
                                    fit: BoxFit.cover,
                                  )
                                : const Center(
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                      color: _brandGreen,
                                    ),
                                  ),
                          )
                        : (imageUrl != null && imageUrl.trim().isNotEmpty)
                            ? RetroProductImage(
                                imageUrl: imageUrl,
                                title: title,
                                productId: 0,
                                fit: BoxFit.cover,
                              )
                            : const Column(
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  Icon(
                                    Icons.add_a_photo_outlined,
                                    color: _brandGreen,
                                    size: 24,
                                  ),
                                  SizedBox(height: 4),
                                  Text(
                                    'Tải ảnh',
                                    style: TextStyle(
                                      fontSize: 10.5,
                                      fontWeight: FontWeight.w700,
                                      color: _brandGreen,
                                    ),
                                  ),
                                ],
                              ),
                  ),
                ),
                if (hasImage)
                  Positioned(
                    top: 3,
                    right: 3,
                    child: InkWell(
                      onTap: onClear,
                      child: const CircleAvatar(
                        radius: 10,
                        backgroundColor: Colors.black54,
                        child: Icon(Icons.close, size: 12, color: Colors.white),
                      ),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: AppTypography.labelStrong.copyWith(
                    fontSize: 13,
                    color: _textPrimary,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  description,
                  style: AppTypography.caption.copyWith(
                    color: _textSecondary,
                    height: 1.35,
                  ),
                ),
                if (privacyNote != null) ...[
                  const SizedBox(height: 4),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Icon(
                        Icons.lock_outline_rounded,
                        size: 13,
                        color: _brandGreenDark,
                      ),
                      const SizedBox(width: 4),
                      Expanded(
                        child: Text(
                          privacyNote,
                          style: AppTypography.caption.copyWith(
                            fontSize: 11,
                            color: _brandGreenDark,
                            fontStyle: FontStyle.italic,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    OutlinedButton.icon(
                      onPressed: onPickImage,
                      style: OutlinedButton.styleFrom(
                        foregroundColor: _brandGreenDark,
                        backgroundColor: Colors.white,
                        side: const BorderSide(color: _inputBorder),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 4,
                        ),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        shape: const StadiumBorder(),
                      ),
                      icon: const Icon(Icons.upload_outlined, size: 14),
                      label: Text(
                        hasImage ? 'Đổi ảnh' : 'Chọn từ máy',
                        style: const TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                    TextButton.icon(
                      onPressed: onEnterUrl,
                      style: TextButton.styleFrom(
                        foregroundColor: _brandGreen,
                        padding: const EdgeInsets.symmetric(
                          horizontal: 6,
                          vertical: 4,
                        ),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      ),
                      icon: const Icon(Icons.link_rounded, size: 14),
                      label: const Text(
                        'Nhập URL',
                        style: TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w600,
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
    );
  }

  Widget _buildAuthenticityCommitmentSection(SellerProductFormViewModel vm) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: _sectionCardDecoration(
        borderColor: vm.authenticityCommitted ? _brandGreen : _cardBorder,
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
              activeColor: _brandGreen,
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

  void _openDemoPhotoLibrarySheet(SellerProductFormViewModel vm) {
    showModalBottomSheet(
      context: context,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(
          top: Radius.circular(DesignTokens.radius2xl),
        ),
      ),
      builder: (ctx) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Thư viện ảnh sản phẩm Vintage',
                      style: AppTypography.headingSmall.copyWith(fontSize: 16.5),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => Navigator.pop(ctx),
                  ),
                ],
              ),
              Text(
                'Chọn nhanh ảnh đồ si rõ nét để xem trước hoặc trình diễn đăng bài.',
                style: AppTypography.caption.copyWith(color: AppColors.textMuted),
              ),
              const SizedBox(height: 12),
              SizedBox(
                height: 220,
                child: GridView.builder(
                  itemCount: ProductImageResolver.curatedDemoPhotos.length,
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 4,
                    crossAxisSpacing: 8,
                    mainAxisSpacing: 8,
                    childAspectRatio: 0.78,
                  ),
                  itemBuilder: (context, idx) {
                    final option = ProductImageResolver.curatedDemoPhotos[idx];
                    final alreadyAdded =
                        vm.imageUrls.contains(option.assetPath);
                    return InkWell(
                      onTap: () {
                        if (!alreadyAdded) {
                          vm.addImageUrl(option.assetPath);
                        }
                        Navigator.pop(ctx);
                      },
                      borderRadius: DesignTokens.borderRadiusMd,
                      child: Column(
                        children: [
                          Expanded(
                            child: Stack(
                              fit: StackFit.expand,
                              children: [
                                ClipRRect(
                                  borderRadius: DesignTokens.borderRadiusMd,
                                  child: Image.asset(
                                    option.assetPath,
                                    fit: BoxFit.cover,
                                  ),
                                ),
                                if (alreadyAdded)
                                  Container(
                                    decoration: BoxDecoration(
                                      color: AppColors.pineDeep.withValues(
                                        alpha: 0.55,
                                      ),
                                      borderRadius: DesignTokens.borderRadiusMd,
                                    ),
                                    child: const Icon(
                                      Icons.check_circle_rounded,
                                      color: Colors.white,
                                      size: 24,
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 3),
                          Text(
                            option.label,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.caption.copyWith(
                              fontSize: 9.5,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
              ),
            ],
          ),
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
          width: 96,
          height: 104,
          decoration: BoxDecoration(
            color: _pageBackground,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: isPrimary ? _brandGreen : _cardBorder,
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
                            width: 96,
                            height: 104,
                            fit: BoxFit.cover,
                          )
                        : Container(
                            color: _pageBackground,
                            child: const Center(
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: _brandGreen,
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
          top: 5,
          right: 5,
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
                  ? _brandGreen.withValues(alpha: 0.94)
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

  void _promptAddImageUrl(SellerProductFormViewModel vm) {
    final urlController = TextEditingController();
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: Colors.white,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: _cardBorder),
        ),
        title: Text(
          'Thêm liên kết ảnh',
          style: AppTypography.headingSmall.copyWith(
            fontSize: 17,
            color: _textPrimary,
          ),
        ),
        content: TextField(
          controller: urlController,
          decoration: _editorialInputDecoration(
            hintText: 'https://...',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            style: TextButton.styleFrom(foregroundColor: _textSecondary),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: _brandGreen,
              foregroundColor: Colors.white,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(10),
              ),
              elevation: 0,
            ),
            onPressed: () {
              if (urlController.text.trim().isNotEmpty) {
                vm.addImageUrl(urlController.text.trim());
              }
              Navigator.pop(ctx);
            },
            child: const Text('Thêm'),
          ),
        ],
      ),
    ).whenComplete(urlController.dispose);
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
          _buildLabeledField(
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
          _buildLabeledField(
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
          const SizedBox(height: 14),

          // Brand (Optional)
          _buildLabeledField(
            label: 'Thương hiệu',
            child: TextFormField(
              controller: _brandController,
              decoration: _editorialInputDecoration(
                hintText: 'VD: Levi\'s, Burberry, Harley Davidson...',
              ),
              onChanged: (v) => vm.brandName = v.trim(),
            ),
          ),
          const SizedBox(height: 14),

          // Pricing and Quantity based on Listing Type
          if (!isAuction) ...[
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  flex: 2,
                  child: _buildLabeledField(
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
                ),
                const SizedBox(width: 10),
                Expanded(
                  flex: 1,
                  child: _buildLabeledField(
                    label: 'Số lượng *',
                    child: TextFormField(
                      controller: _quantityController,
                      keyboardType: TextInputType.number,
                      decoration: _editorialInputDecoration(
                        hintText: '1',
                      ),
                      validator: (v) {
                        final q = int.tryParse(v ?? '');
                        if (q == null || q < 1) return '>= 1';
                        return null;
                      },
                      onChanged: (v) => vm.quantity = int.tryParse(v) ?? 1,
                    ),
                  ),
                ),
              ],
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
            const SizedBox(height: 10),
            const Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: EdgeInsets.only(top: 1),
                  child: Icon(
                    Icons.info_outline,
                    size: 16,
                    color: _brandGreen,
                  ),
                ),
                SizedBox(width: 6),
                Expanded(
                  child: Text(
                    'Sản phẩm đấu giá là món đồ độc bản, hệ thống mặc định số lượng là 1.',
                    style: TextStyle(
                      fontSize: 12.5,
                      color: _textSecondary,
                      height: 1.35,
                    ),
                  ),
                ),
              ],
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
                      selectedColor: _brandGreenSoft,
                      backgroundColor: _pageBackground,
                      side: BorderSide(
                        color: selected ? _brandGreen : _inputBorder,
                      ),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(20),
                      ),
                      labelStyle: TextStyle(
                        color: selected ? _brandGreenDark : _textSecondary,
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
          ],
        ],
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
                selectedColor: _brandGreenSoft,
                backgroundColor: _pageBackground,
                side: BorderSide(
                  color: isSelected ? _brandGreen : _inputBorder,
                ),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(20),
                ),
                labelStyle: TextStyle(
                  color: isSelected ? _brandGreenDark : _textSecondary,
                  fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
                  fontSize: 12.5,
                ),
                onSelected: (selected) {
                  if (selected) vm.setCondition(cond.key);
                },
              );
            }).toList(),
          ),
          const SizedBox(height: 8),
          Text(
            ProductImageResolver.conditionDescription(vm.condition),
            style: AppTypography.caption.copyWith(
              color: _brandGreenDark,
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
          _buildLabeledField(
            label: 'Khu vực bán',
            child: TextFormField(
              controller: _locationController,
              decoration: _editorialInputDecoration(
                hintText: 'VD: Quận 1, TP. Hồ Chí Minh',
                prefixIcon: const Icon(Icons.location_on_outlined),
              ),
              onChanged: vm.setLocation,
            ),
          ),
          const SizedBox(height: 14),
          _buildLabeledField(
            label: 'Phương thức giao hàng',
            child: TextFormField(
              controller: _shippingController,
              keyboardType: TextInputType.multiline,
              minLines: 2,
              maxLines: 4,
              decoration: _editorialInputDecoration(
                hintText: 'VD: Giao hàng toàn quốc, cho kiểm tra trước khi nhận',
                prefixIcon: const Icon(Icons.local_shipping_outlined),
              ),
              onChanged: vm.setShippingNote,
            ),
          ),
        ],
      ),
    );
  }

  void _showPreviewSheet(SellerProductFormViewModel vm) {
    final previewTitle = _titleController.text.trim().isNotEmpty
        ? _titleController.text.trim()
        : 'Sản phẩm Vintage chưa đặt tên';
    final previewPrice = vm.listingType == 'AUCTION'
        ? (double.tryParse(_startPriceController.text.trim()) ?? 0)
        : (double.tryParse(_priceController.text.trim()) ?? 0);
    final previewImage = vm.imageUrls.isNotEmpty
        ? vm.imageUrls.first
        : ProductImageResolver.fallbackAssetFor(
            title: previewTitle,
            categoryName: vm.categoryName,
            id: 1,
          );

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(
          top: Radius.circular(DesignTokens.radius2xl),
        ),
      ),
      builder: (ctx) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Xem trước bài đăng của bạn',
                      style: AppTypography.headingSmall.copyWith(fontSize: 17),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => Navigator.pop(ctx),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Center(
                child: SizedBox(
                  width: 210,
                  height: 332,
                  child: RetroProductCard(
                    id: 999,
                    title: previewTitle,
                    price: previewPrice,
                    primaryImageUrl: previewImage,
                    condition: vm.condition,
                    categoryName: vm.categoryName.isNotEmpty
                        ? vm.categoryName
                        : 'Vintage',
                    distanceLabel: '0,5 km',
                    showConditionPercent: true,
                    sellerName: 'Tiệm của bạn',
                  ),
                ),
              ),
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: AppColors.creamBadgeSoft,
                  borderRadius: DesignTokens.borderRadiusMd,
                  border: Border.all(color: AppColors.creamBadgeBorder),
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
                          color: AppColors.creamBadgeText,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
              SizedBox(
                width: double.infinity,
                height: 48,
                child: ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: _brandGreen,
                    foregroundColor: Colors.white,
                    elevation: 0,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                  ),
                  onPressed: () {
                    Navigator.pop(ctx);
                    _submitForm(vm, submitForReview: true);
                  },
                  child: const Text(
                    'Xác nhận gửi phê duyệt',
                    style: TextStyle(fontWeight: FontWeight.w700),
                  ),
                ),
              ),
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
                color: _brandGreenSoft,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: const Color(0xFFA7F3D0)),
              ),
              child: const Row(
                children: [
                  Icon(
                    Icons.verified_user_outlined,
                    size: 16,
                    color: _brandGreenDark,
                  ),
                  SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Bài đăng sẽ được đội ngũ izithrift kiểm tra nhanh trước khi hiển thị công khai.',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: _brandGreenDark,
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
                      onPressed: canSubmitForReview
                          ? () => _submitForm(vm, submitForReview: true)
                          : null,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: _brandGreen,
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

  Future<void> _submitForm(
    SellerProductFormViewModel vm, {
    required bool submitForReview,
  }) async {
    vm.title = _titleController.text.trim();
    vm.description = _descriptionController.text.trim();
    vm.brandName = _brandController.text.trim();
    vm.defectInfo = _defectController.text.trim();
    vm.location = _locationController.text.trim();
    vm.shippingNote = _shippingController.text.trim();
    if (vm.listingType == 'AUCTION') {
      final startPrice =
          double.tryParse(_startPriceController.text.trim()) ?? 0.0;
      vm.startingPrice = startPrice;
      vm.price = startPrice;
      vm.quantity = 1;
      vm.minBidIncrement =
          double.tryParse(_bidIncrementController.text.trim()) ?? 10000.0;
      if (vm.auctionStartsAt == null || vm.auctionEndsAt == null) {
        _setAuctionDuration(vm, const Duration(minutes: 15));
      }
    } else {
      vm.price = double.tryParse(_priceController.text.trim()) ?? 0.0;
      vm.quantity = int.tryParse(_quantityController.text.trim()) ?? 1;
    }

    if (submitForReview) {
      if (!_formKey.currentState!.validate()) {
        return;
      }
      if (!vm.hasLabelImage) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text(
              'Vui lòng tải lên ảnh tem, mác hoặc chi tiết nhận diện sản phẩm.',
            ),
          ),
        );
        return;
      }
      if (!vm.hasVerificationImage) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text(
              'Vui lòng tải lên ảnh định danh đặt cạnh giấy viết tay tên shop + ngày đăng.',
            ),
          ),
        );
        return;
      }
      if (!vm.authenticityCommitted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text(
              'Vui lòng tích cam kết hàng thật trước khi gửi đăng bán.',
            ),
          ),
        );
        return;
      }
    } else {
      if (vm.title.isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Vui lòng nhập tên sản phẩm trước khi lưu nháp.'),
          ),
        );
        return;
      }
    }

    final res = await vm.submit(submitForReview: submitForReview);
    if (!mounted) return;

    if (res != null) {
      if (submitForReview) {
        await _showPendingModerationDialog(res);
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Đã lưu bản nháp "${res.title}".')),
        );
        context.pushReplacement(AppRoutes.sellerListingsPath('DRAFT'));
      }
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppColors.priceCrimson,
          content: Text(
            vm.state.maybeWhen(
              error: (err, _) => err,
              orElse: () => 'Lỗi khi lưu sản phẩm.',
            ),
          ),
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
                backgroundColor: _brandGreen,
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

  const _ConditionOption(this.key, this.label);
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
