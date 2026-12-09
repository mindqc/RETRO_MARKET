import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/services/vn_location_service.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/widgets/vn_location_picker_sheet.dart';
import '../models/user_address_model.dart';
import '../viewmodels/address_view_model.dart';

/// M-PF-04: Add / Edit Shipping Address Screen
class AddEditAddressScreen extends ConsumerStatefulWidget {
  final UserAddressModel? addressToEdit;

  const AddEditAddressScreen({super.key, this.addressToEdit});

  @override
  ConsumerState<AddEditAddressScreen> createState() =>
      _AddEditAddressScreenState();
}

class _AddEditAddressScreenState extends ConsumerState<AddEditAddressScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _phoneController = TextEditingController();
  final _provinceController = TextEditingController();
  final _districtController = TextEditingController();
  final _streetController = TextEditingController();

  bool _isDefault = false;
  bool _isSubmitting = false;
  bool _isLoadingLocations = false;
  String? _selectedProvinceId;
  ApiException? _lastApiException;

  bool get _isEditMode => widget.addressToEdit != null;

  @override
  void initState() {
    super.initState();
    if (_isEditMode) {
      final addr = widget.addressToEdit!;
      _nameController.text = addr.recipientName;
      _phoneController.text = addr.recipientPhone;
      _provinceController.text = addr.provinceCity;
      _districtController.text = addr.districtWard;
      _streetController.text = addr.streetAddress;
      _isDefault = addr.isDefault;
    }
    _preloadLocations();
  }

  Future<void> _preloadLocations() async {
    try {
      await VnLocationService.instance.ensureLoaded();
      if (!mounted) return;
      if (_provinceController.text.trim().isNotEmpty &&
          _selectedProvinceId == null) {
        final matched = VnLocationService.instance
            .findProvinceByName(_provinceController.text);
        if (matched != null) {
          setState(() {
            _selectedProvinceId = matched.id;
          });
        }
      }
    } catch (_) {
      // Sẽ thử tải lại khi người dùng bấm chọn.
    }
  }

  Future<bool> _ensureLocationsReady() async {
    if (VnLocationService.instance.isLoaded) return true;
    setState(() => _isLoadingLocations = true);
    try {
      await VnLocationService.instance.ensureLoaded();
      if (mounted &&
          _selectedProvinceId == null &&
          _provinceController.text.trim().isNotEmpty) {
        final matched = VnLocationService.instance
            .findProvinceByName(_provinceController.text);
        _selectedProvinceId = matched?.id;
      }
      return true;
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text('Không thể tải dữ liệu địa chỉ Việt Nam: $e'),
          ),
        );
      }
      return false;
    } finally {
      if (mounted) setState(() => _isLoadingLocations = false);
    }
  }

  Future<void> _openProvincePicker() async {
    FocusScope.of(context).unfocus();
    final ready = await _ensureLocationsReady();
    if (!ready || !mounted) return;

    final service = VnLocationService.instance;
    final provinces = service.provinces;
    VnProvince? currentProvince;
    if (_selectedProvinceId != null) {
      for (final p in provinces) {
        if (p.id == _selectedProvinceId) {
          currentProvince = p;
          break;
        }
      }
    } else if (_provinceController.text.trim().isNotEmpty) {
      currentProvince = service.findProvinceByName(_provinceController.text);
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
    final changed = _selectedProvinceId != picked.id ||
        _provinceController.text.trim() != picked.name;
    setState(() {
      _selectedProvinceId = picked.id;
      _provinceController.text = picked.name;
      if (changed) {
        _districtController.clear();
      }
    });
  }

  Future<void> _openWardPicker() async {
    FocusScope.of(context).unfocus();
    final ready = await _ensureLocationsReady();
    if (!ready || !mounted) return;

    final service = VnLocationService.instance;
    if (_selectedProvinceId == null &&
        _provinceController.text.trim().isNotEmpty) {
      _selectedProvinceId =
          service.findProvinceByName(_provinceController.text)?.id;
    }

    if (_selectedProvinceId == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Vui lòng chọn Tỉnh / Thành phố trước.'),
        ),
      );
      return;
    }

    final wards = service.wardsForProvince(_selectedProvinceId);
    final currentWard = service.findWardByName(
      _selectedProvinceId!,
      _districtController.text,
    );

    final picked = await showVnLocationPickerSheet<VnWard>(
      context: context,
      title: 'Chọn Phường / Xã',
      subtitle: _provinceController.text.trim(),
      searchHint: 'Tìm Phường/Xã (vd: Ben Nghe, Hoan Kiem...)',
      items: wards,
      labelBuilder: (w) => w.name,
      searchKeyBuilder: (w) => w.searchKey,
      selectedItem: currentWard,
      equals: (a, b) => a.id == b.id,
    );

    if (picked == null || !mounted) return;
    setState(() {
      _districtController.text = picked.name;
    });
  }

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    _provinceController.dispose();
    _districtController.dispose();
    _streetController.dispose();
    super.dispose();
  }

  /// Validates standard 10-digit Vietnamese mobile phone number
  String? _validateVietnamesePhone(String? val) {
    if (val == null || val.trim().isEmpty) {
      return 'Vui lòng nhập số điện thoại người nhận.';
    }
    final normalized = val.trim().replaceAll(' ', '').replaceAll('.', '');
    final regex = RegExp(r'^(03|05|07|08|09)[0-9]{8}$');
    if (!regex.hasMatch(normalized)) {
      return 'Số điện thoại không hợp lệ (Phải gồm 10 số bắt đầu bằng 03, 05, 07, 08, 09).';
    }
    return null;
  }

  Future<void> _submitAddress() async {
    if (!_formKey.currentState!.validate()) return;

    setState(() {
      _isSubmitting = true;
      _lastApiException = null;
    });

    final addressVm = ref.read(addressViewModelProvider);
    final normalizedPhone =
        _phoneController.text.trim().replaceAll(' ', '').replaceAll('.', '');

    try {
      if (_isEditMode) {
        await addressVm.updateAddress(
          id: widget.addressToEdit!.id,
          recipientName: _nameController.text.trim(),
          recipientPhone: normalizedPhone,
          provinceCity: _provinceController.text.trim(),
          districtWard: _districtController.text.trim(),
          streetAddress: _streetController.text.trim(),
          isDefault: _isDefault,
        );
      } else {
        await addressVm.createAddress(
          recipientName: _nameController.text.trim(),
          recipientPhone: normalizedPhone,
          provinceCity: _provinceController.text.trim(),
          districtWard: _districtController.text.trim(),
          streetAddress: _streetController.text.trim(),
          isDefault: _isDefault,
        );
      }

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.pineDeep,
            content: Text(
              _isEditMode
                  ? 'Cập nhật địa chỉ thành công!'
                  : 'Thêm địa chỉ mới thành công!',
            ),
          ),
        );
        Navigator.of(context).pop();
      }
    } catch (e) {
      if (!mounted) return;
      if (e is ApiException) {
        setState(() => _lastApiException = e);
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text('Không thể lưu địa chỉ: $e'),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _isSubmitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        title: Text(_isEditMode ? 'Chỉnh sửa địa chỉ' : 'Thêm địa chỉ mới'),
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(DesignTokens.spaceLg),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (_lastApiException != null) ...[
                  Container(
                    padding: const EdgeInsets.all(DesignTokens.spaceMd),
                    decoration: BoxDecoration(
                      color: AppColors.priceCrimsonSoft,
                      borderRadius: DesignTokens.borderRadiusMd,
                      border: Border.all(color: AppColors.priceCrimsonBorder),
                    ),
                    child: Text(
                      _lastApiException!.message,
                      style: AppTypography.bodySmall.copyWith(
                        color: AppColors.priceCrimson,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                  const SizedBox(height: DesignTokens.spaceLg),
                ],

                Container(
                  padding: const EdgeInsets.all(DesignTokens.spaceLg),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceCard,
                    borderRadius: DesignTokens.borderRadiusBanner,
                    border: Border.all(color: AppColors.borderWarm),
                    boxShadow: DesignTokens.cardElevation,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      // Recipient Name
                      Text('Tên người nhận', style: AppTypography.labelMedium),
                      const SizedBox(height: DesignTokens.spaceXs),
                      TextFormField(
                        controller: _nameController,
                        decoration: const InputDecoration(
                          hintText: 'Họ và tên người nhận hàng',
                          prefixIcon: Icon(Icons.person_outline, size: 20),
                        ),
                        validator: (val) {
                          if (val == null || val.trim().isEmpty) {
                            return 'Vui lòng nhập tên người nhận.';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: DesignTokens.spaceLg),

                      // Recipient Phone
                      Text('Số điện thoại', style: AppTypography.labelMedium),
                      const SizedBox(height: DesignTokens.spaceXs),
                      TextFormField(
                        controller: _phoneController,
                        keyboardType: TextInputType.phone,
                        decoration: const InputDecoration(
                          hintText: '0901234567',
                          prefixIcon: Icon(Icons.phone_outlined, size: 20),
                        ),
                        validator: _validateVietnamesePhone,
                      ),
                      const SizedBox(height: DesignTokens.spaceLg),

                      // Province / City
                      Text(
                        'Tỉnh / Thành phố',
                        style: AppTypography.labelMedium,
                      ),
                      const SizedBox(height: DesignTokens.spaceXs),
                      TextFormField(
                        controller: _provinceController,
                        readOnly: true,
                        onTap: _isLoadingLocations ? null : _openProvincePicker,
                        decoration: InputDecoration(
                          hintText: 'Chọn Tỉnh / Thành phố',
                          prefixIcon: const Icon(Icons.map_outlined, size: 20),
                          suffixIcon: _isLoadingLocations
                              ? const Padding(
                                  padding: EdgeInsets.all(12),
                                  child: SizedBox(
                                    width: 16,
                                    height: 16,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                    ),
                                  ),
                                )
                              : const Icon(Icons.keyboard_arrow_down_rounded),
                        ),
                        validator: (val) => val == null || val.trim().isEmpty
                            ? 'Vui lòng chọn Tỉnh/Thành phố.'
                            : null,
                      ),
                      const SizedBox(height: DesignTokens.spaceLg),

                      // Ward / Commune
                      Text(
                        'Phường / Xã',
                        style: AppTypography.labelMedium,
                      ),
                      const SizedBox(height: DesignTokens.spaceXs),
                      TextFormField(
                        controller: _districtController,
                        readOnly: true,
                        onTap: _isLoadingLocations ? null : _openWardPicker,
                        decoration: InputDecoration(
                          hintText: _provinceController.text.trim().isEmpty
                              ? 'Chọn Tỉnh / Thành phố trước'
                              : 'Chọn Phường / Xã',
                          prefixIcon: const Icon(
                            Icons.location_city_outlined,
                            size: 20,
                          ),
                          suffixIcon:
                              const Icon(Icons.keyboard_arrow_down_rounded),
                        ),
                        validator: (val) => val == null || val.trim().isEmpty
                            ? 'Vui lòng chọn Phường/Xã.'
                            : null,
                      ),
                      const SizedBox(height: DesignTokens.spaceLg),

                      // Street Address
                      Text(
                        'Địa chỉ chi tiết (Số nhà, tên đường, tòa nhà)',
                        style: AppTypography.labelMedium,
                      ),
                      const SizedBox(height: DesignTokens.spaceXs),
                      TextFormField(
                        controller: _streetController,
                        maxLines: 2,
                        decoration: const InputDecoration(
                          hintText: 'Ví dụ: Số 45 Lê Duẩn, Chung cư X...',
                        ),
                        validator: (val) => val == null || val.trim().isEmpty
                            ? 'Vui lòng nhập số nhà, tên đường.'
                            : null,
                      ),
                      const SizedBox(height: DesignTokens.spaceLg),

                      // Default Switch
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: DesignTokens.spaceMd,
                          vertical: 10,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.surfaceWarm,
                          borderRadius: DesignTokens.borderRadiusMd,
                          border: Border.all(color: AppColors.borderWarm),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    'Đặt làm địa chỉ mặc định',
                                    style: AppTypography.bodyMedium.copyWith(
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                  Text(
                                    'Tự động chọn khi thanh toán đơn mua',
                                    style: AppTypography.caption,
                                  ),
                                ],
                              ),
                            ),
                            Switch(
                              value: _isDefault,
                              activeColor: AppColors.ctaTerracotta,
                              onChanged: (val) =>
                                  setState(() => _isDefault = val),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: DesignTokens.spaceXl),

                      // Save Button
                      SizedBox(
                        width: double.infinity,
                        child: ElevatedButton(
                          onPressed: _isSubmitting ? null : _submitAddress,
                          child: _isSubmitting
                              ? const SizedBox(
                                  height: 20,
                                  width: 20,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2,
                                    color: AppColors.textLight,
                                  ),
                                )
                              : Text(
                                  _isEditMode ? 'Lưu cập nhật' : 'Thêm địa chỉ',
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
      ),
    );
  }
}
