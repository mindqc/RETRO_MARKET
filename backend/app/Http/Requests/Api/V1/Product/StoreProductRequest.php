<?php

namespace App\Http\Requests\Api\V1\Product;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['submit_for_review', 'save_as_draft', 'authenticity_committed'] as $boolField) {
            if ($this->has($boolField)) {
                $parsed = filter_var($this->input($boolField), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $normalized[$boolField] = $parsed;
                }
            }
        }

        if ($this->has('listing_type') && is_string($this->input('listing_type'))) {
            $normalized['listing_type'] = strtoupper(trim($this->input('listing_type')));
        }

        if ($this->has('status') && is_string($this->input('status'))) {
            $normalized['status'] = strtoupper(trim($this->input('status')));
        }

        if ($this->has('brand_id')) {
            $rawBrandId = $this->input('brand_id');
            if ($rawBrandId === '' || $rawBrandId === null || (is_numeric($rawBrandId) && (int) $rawBrandId <= 0)) {
                $normalized['brand_id'] = null;
            }
        }

        if ($this->has('brand_name') && is_string($this->input('brand_name'))) {
            $trimmedBrand = trim($this->input('brand_name'));
            $normalized['brand_name'] = $trimmedBrand === '' ? null : $trimmedBrand;
        }

        if ($this->has('condition_percent')) {
            $rawPercent = $this->input('condition_percent');
            if ($rawPercent === '' || $rawPercent === null) {
                $normalized['condition_percent'] = null;
            }
        }

        if ($this->has('color') && is_string($this->input('color'))) {
            $trimmedColor = trim($this->input('color'));
            $normalized['color'] = $trimmedColor === '' ? null : $trimmedColor;
        }

        if (! $this->filled('total_quantity')) {
            foreach (['quantity', 'stock', 'stock_quantity', 'available_quantity'] as $qtyAlias) {
                if ($this->filled($qtyAlias)) {
                    $normalized['total_quantity'] = $this->input($qtyAlias);
                    break;
                }
            }
        }

        $rawLaunchMode = $this->filled('launch_mode')
            ? $this->input('launch_mode')
            : $this->input('auction_launch_mode');
        if (is_string($rawLaunchMode) && trim($rawLaunchMode) !== '') {
            $normalized['launch_mode'] = strtoupper(trim($rawLaunchMode));
        }

        if (! $this->filled('duration_minutes') && $this->filled('auction_duration_minutes')) {
            $normalized['duration_minutes'] = $this->input('auction_duration_minutes');
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    public function rules(): array
    {
        $isDraft = filter_var($this->input('save_as_draft', false), FILTER_VALIDATE_BOOLEAN)
            || strtoupper(trim((string) $this->input('status', ''))) === 'DRAFT'
            || ($this->has('submit_for_review') && ! filter_var($this->input('submit_for_review'), FILTER_VALIDATE_BOOLEAN));

        $labelUrlRule = $this->hasFile('label_image_url')
            ? ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
            : ($isDraft
                ? ['nullable', 'string', 'max:500']
                : ['required_without:label_image', 'nullable', 'string', 'max:500']);

        $verificationUrlRule = $this->hasFile('verification_image_url')
            ? ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
            : ($isDraft
                ? ['nullable', 'string', 'max:500']
                : ['required_without:verification_image', 'nullable', 'string', 'max:500']);

        $isSingleUploadedImage = $this->hasFile('images') && ! is_array($this->file('images'));
        $isSingleDefectImage = $this->hasFile('defect_images') && ! is_array($this->file('defect_images'));
        $isSingleDefectPhoto = $this->hasFile('defect_photos') && ! is_array($this->file('defect_photos'));

        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['required_without:brand_name', 'nullable', 'integer', 'exists:brands,id'],
            'brand_name' => ['required_without:brand_id', 'nullable', 'string', 'min:2', 'max:100'],
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'condition' => ['required', 'string', 'in:NEW_WITH_TAGS,LIKE_NEW,GOOD,FAIR,VINTAGE_WORN'],
            'condition_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'color' => ['nullable', 'string', 'max:60'],
            'defect_info' => ['required', 'string', 'regex:/\S/'],
            'listing_type' => ['required', 'string', 'in:FIXED_PRICE,AUCTION'],
            'status' => ['nullable', 'string', 'in:DRAFT,PENDING,PENDING_REVIEW'],
            'save_as_draft' => ['nullable', 'boolean'],
            'price' => ['required', 'numeric', 'gt:0'],
            'total_quantity' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'stock' => ['nullable', 'integer', 'min:1'],
            'stock_quantity' => ['nullable', 'integer', 'min:1'],
            'available_quantity' => ['nullable', 'integer', 'min:1'],
            'submit_for_review' => ['nullable', 'boolean'],
            'images' => $isSingleUploadedImage
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
                : ['nullable', 'array', 'max:8'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image_urls' => ['nullable', 'array'],
            'image_urls.*' => ['string'],
            'defect_images' => $isSingleDefectImage
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
                : ['nullable', 'array', 'max:5'],
            'defect_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'defect_photos' => $isSingleDefectPhoto
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
                : ['nullable', 'array', 'max:5'],
            'defect_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'defect_image_urls' => ['nullable', 'array', 'max:5'],
            'defect_image_urls.*' => ['string', 'max:500'],
            'label_image_url' => $labelUrlRule,
            'label_image' => $isDraft
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
                : ['required_without:label_image_url', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'verification_image_url' => $verificationUrlRule,
            'verification_image' => $isDraft
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
                : ['required_without:verification_image_url', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'authenticity_committed' => $isDraft ? ['nullable', 'boolean'] : ['required', 'accepted'],
            'session_id' => ['nullable', 'integer', 'exists:auction_sessions,id'],
            'starting_price' => ['nullable', 'numeric', 'gt:0'],
            'reserve_price' => ['nullable', 'numeric', 'gt:0'],
            'min_bid_increment' => ['nullable', 'numeric', 'gt:0'],
            'buy_now_price' => ['nullable', 'numeric', 'gt:0'],
            'auction_starts_at' => ['nullable', 'date'],
            'auction_ends_at' => ['nullable', 'date', 'after:auction_starts_at'],
            'launch_mode' => ['nullable', 'string', 'in:IMMEDIATE,MANUAL'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
            'auction_duration_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Tiêu đề sản phẩm không được để trống.',
            'title.min' => 'Tiêu đề sản phẩm phải có ít nhất 5 ký tự.',
            'category_id.required' => 'Vui lòng chọn danh mục sản phẩm.',
            'category_id.exists' => 'Danh mục đã chọn không tồn tại.',
            'brand_id.required_without' => 'Vui lòng chọn thương hiệu có sẵn hoặc nhập tên thương hiệu.',
            'brand_id.exists' => 'Thương hiệu đã chọn không tồn tại.',
            'brand_name.required_without' => 'Vui lòng chọn thương hiệu có sẵn hoặc nhập tên thương hiệu.',
            'brand_name.min' => 'Tên thương hiệu phải có ít nhất 2 ký tự.',
            'brand_name.max' => 'Tên thương hiệu không được vượt quá 100 ký tự.',
            'condition.required' => 'Vui lòng chọn tình trạng sản phẩm (BR-PR-03).',
            'condition.in' => 'Tình trạng sản phẩm không hợp lệ.',
            'condition_percent.integer' => 'Phần trăm độ mới phải là số nguyên.',
            'condition_percent.min' => 'Phần trăm độ mới phải từ 1% đến 100%.',
            'condition_percent.max' => 'Phần trăm độ mới phải từ 1% đến 100%.',
            'color.max' => 'Tên màu sắc không được vượt quá 60 ký tự.',
            'defect_info.required' => 'Mô tả khuyết điểm là bắt buộc đối với đồ secondhand (BR-PR-03).',
            'defect_info.regex' => 'Mô tả khuyết điểm không được chỉ chứa khoảng trắng (BR-PR-03).',
            'listing_type.required' => 'Vui lòng chọn hình thức bán (Giá cố định hoặc Đấu giá).',
            'price.required' => 'Vui lòng nhập giá bán của sản phẩm.',
            'price.gt' => 'Giá bán sản phẩm phải lớn hơn 0 VND.',
            'total_quantity.integer' => 'Số lượng sản phẩm phải là số nguyên.',
            'total_quantity.min' => 'Số lượng sản phẩm phải lớn hơn hoặc bằng 1.',
            'quantity.integer' => 'Số lượng sản phẩm phải là số nguyên.',
            'quantity.min' => 'Số lượng sản phẩm phải lớn hơn hoặc bằng 1.',
            'stock.integer' => 'Số lượng sản phẩm phải là số nguyên.',
            'stock.min' => 'Số lượng sản phẩm phải lớn hơn hoặc bằng 1.',
            'images.max' => 'Tối đa chỉ được tải lên 8 ảnh cho mỗi sản phẩm.',
            'images.*.max' => 'Dung lượng mỗi ảnh không được vượt quá 5MB (NFR-SEC-05).',
            'images.*.mimes' => 'Ảnh sản phẩm phải có định dạng jpg, jpeg, png hoặc webp.',
            'defect_images.max' => 'Tối đa chỉ được tải lên 5 ảnh chi tiết khuyết điểm.',
            'defect_images.*.image' => 'Ảnh khuyết điểm phải là tệp hình ảnh hợp lệ.',
            'defect_images.*.mimes' => 'Ảnh khuyết điểm phải có định dạng jpg, jpeg, png hoặc webp.',
            'defect_images.*.max' => 'Dung lượng mỗi ảnh khuyết điểm không được vượt quá 5MB.',
            'label_image_url.required' => 'Vui lòng cung cấp ảnh tem/mác hoặc chi tiết nhận diện sản phẩm.',
            'label_image_url.required_without' => 'Vui lòng cung cấp ảnh tem/mác hoặc chi tiết nhận diện sản phẩm.',
            'label_image_url.image' => 'Ảnh tem/mác phải là tệp hình ảnh hợp lệ.',
            'label_image_url.mimes' => 'Ảnh tem/mác phải có định dạng jpg, jpeg, png hoặc webp.',
            'label_image_url.max' => 'Dung lượng ảnh tem/mác không được vượt quá 5MB.',
            'label_image.required_without' => 'Vui lòng cung cấp ảnh tem/mác hoặc chi tiết nhận diện sản phẩm.',
            'label_image.image' => 'Ảnh tem/mác phải là tệp hình ảnh hợp lệ.',
            'label_image.mimes' => 'Ảnh tem/mác phải có định dạng jpg, jpeg, png hoặc webp.',
            'label_image.max' => 'Dung lượng ảnh tem/mác không được vượt quá 5MB.',
            'verification_image_url.required' => 'Vui lòng cung cấp ảnh chụp sản phẩm kèm giấy viết tay tên shop và ngày đăng.',
            'verification_image_url.required_without' => 'Vui lòng cung cấp ảnh chụp sản phẩm kèm giấy viết tay tên shop và ngày đăng.',
            'verification_image_url.image' => 'Ảnh định danh sản phẩm phải là tệp hình ảnh hợp lệ.',
            'verification_image_url.mimes' => 'Ảnh định danh sản phẩm phải có định dạng jpg, jpeg, png hoặc webp.',
            'verification_image_url.max' => 'Dung lượng ảnh định danh sản phẩm không được vượt quá 5MB.',
            'verification_image.required_without' => 'Vui lòng cung cấp ảnh chụp sản phẩm kèm giấy viết tay tên shop và ngày đăng.',
            'verification_image.image' => 'Ảnh định danh sản phẩm phải là tệp hình ảnh hợp lệ.',
            'verification_image.mimes' => 'Ảnh định danh sản phẩm phải có định dạng jpg, jpeg, png hoặc webp.',
            'verification_image.max' => 'Dung lượng ảnh định danh sản phẩm không được vượt quá 5MB.',
            'authenticity_committed.required' => 'Người bán bắt buộc phải cam kết sản phẩm là hàng thật.',
            'authenticity_committed.accepted' => 'Người bán bắt buộc phải cam kết sản phẩm là hàng thật.',
            'launch_mode.in' => 'Chế độ mở phiên đấu giá phải là IMMEDIATE hoặc MANUAL.',
            'duration_minutes.integer' => 'Thời lượng phiên đấu giá phải là số nguyên (phút).',
            'duration_minutes.min' => 'Thời lượng phiên đấu giá tối thiểu là 1 phút.',
            'duration_minutes.max' => 'Thời lượng phiên đấu giá không được vượt quá 43200 phút.',
        ];
    }
}
