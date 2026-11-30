<?php

namespace App\Http\Requests\Api\V1\Profile;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $sellerProfileId = $this->user()?->sellerProfile?->id;

        return [
            'display_name' => ['sometimes', 'string', 'min:2', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9]{10,11}$/'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'avatar_url' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $trimmed = trim($value);
                    if ($trimmed === '') {
                        return;
                    }

                    $isRelativeStorage = str_starts_with($trimmed, '/storage/');
                    $isValidHttpUrl = filter_var($trimmed, FILTER_VALIDATE_URL) !== false
                        && preg_match('/^https?:\/\//i', $trimmed) === 1;

                    if (! $isRelativeStorage && ! $isValidHttpUrl) {
                        $fail('Đường dẫn ảnh đại diện phải là URL http/https hợp lệ hoặc đường dẫn /storage/.');
                    }
                },
            ],
            'shop_slug' => [
                'nullable',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('seller_profiles', 'shop_slug')->ignore($sellerProfileId),
            ],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'display_name.min' => 'Tên hiển thị phải có độ dài từ 2 ký tự trở lên.',
            'phone.regex' => 'Số điện thoại phải gồm 10 đến 11 chữ số.',
            'avatar_url.max' => 'Đường dẫn ảnh đại diện không được vượt quá 2048 ký tự.',
            'avatar.max' => 'Dung lượng ảnh đại diện không được vượt quá 5MB (NFR-SEC-05).',
            'avatar.mimes' => 'Ảnh đại diện phải có định dạng jpg, jpeg, png hoặc webp.',
            'shop_slug.unique' => 'Đường dẫn định danh tiệm đồ si (shop_slug) này đã được sử dụng.',
        ];
    }
}
