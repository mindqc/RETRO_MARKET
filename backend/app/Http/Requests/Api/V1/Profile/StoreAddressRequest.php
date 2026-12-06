<?php

namespace App\Http\Requests\Api\V1\Profile;

use Illuminate\Foundation\Http\FormRequest;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $recipientName = $this->input('recipient_name')
            ?? $this->input('full_name')
            ?? $this->input('name');

        $rawPhone = $this->input('recipient_phone') ?? $this->input('phone');
        $recipientPhone = is_string($rawPhone)
            ? preg_replace('/[\s\-\.]+/', '', trim($rawPhone))
            : $rawPhone;

        $provinceCity = $this->input('province_city')
            ?? $this->input('province')
            ?? $this->input('city');

        $districtWard = $this->input('district_ward');
        if (empty($districtWard)) {
            $ward = trim((string) ($this->input('ward') ?? ''));
            $district = trim((string) ($this->input('district') ?? ''));
            $combined = array_values(array_filter([$ward, $district], static fn (string $v): bool => $v !== ''));
            if (! empty($combined)) {
                $districtWard = implode(', ', $combined);
            }
        }

        $streetAddress = $this->input('street_address')
            ?? $this->input('detail_address')
            ?? $this->input('address_line')
            ?? $this->input('address');

        $this->merge(array_filter([
            'recipient_name' => is_string($recipientName) ? trim($recipientName) : $recipientName,
            'recipient_phone' => $recipientPhone,
            'province_city' => is_string($provinceCity) ? trim($provinceCity) : $provinceCity,
            'district_ward' => is_string($districtWard) ? trim($districtWard) : $districtWard,
            'street_address' => is_string($streetAddress) ? trim($streetAddress) : $streetAddress,
        ], static fn ($value): bool => $value !== null));
    }

    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'min:2', 'max:100'],
            'recipient_phone' => ['required', 'string', 'regex:/^[0-9]{10,11}$/'],
            'province_city' => ['required', 'string', 'max:100'],
            'district_ward' => ['required', 'string', 'max:100'],
            'street_address' => ['required', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'recipient_name.required' => 'Họ và tên người nhận không được để trống.',
            'recipient_phone.required' => 'Số điện thoại người nhận không được để trống.',
            'recipient_phone.regex' => 'Số điện thoại phải gồm 10 đến 11 chữ số.',
            'province_city.required' => 'Tỉnh/Thành phố không được để trống.',
            'district_ward.required' => 'Quận/Huyện hoặc Phường/Xã không được để trống.',
            'street_address.required' => 'Địa chỉ cụ thể không được để trống.',
        ];
    }
}
