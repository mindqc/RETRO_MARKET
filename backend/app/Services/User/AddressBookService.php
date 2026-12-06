<?php

namespace App\Services\User;

use App\Exceptions\RolePermissionDeniedException;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AddressBookService
{
    /**
     * List all shipping addresses of the user (M-PF-03).
     */
    public function listUserAddresses(User $user): Collection
    {
        return $user->addresses()
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Create a new shipping address, ensuring single-default invariant (M-PF-04).
     */
    public function createAddress(User $user, array $data): UserAddress
    {
        $data = UserAddress::sanitizeAddressParts($data);

        return DB::transaction(function () use ($user, $data) {
            User::where('id', $user->id)->lockForUpdate()->first();

            $isFirstAddress = $user->addresses()->doesntExist();
            $shouldBeDefault = $isFirstAddress || ! empty($data['is_default']);

            if ($shouldBeDefault) {
                $user->addresses()->update(['is_default' => false]);
                $data['is_default'] = true;
            } else {
                $data['is_default'] = false;
            }

            return $user->addresses()->create($data);
        });
    }

    /**
     * Update an address, verifying ownership and maintaining single-default invariant.
     *
     * @throws RolePermissionDeniedException
     */
    public function updateAddress(User $user, int $addressId, array $data): UserAddress
    {
        return DB::transaction(function () use ($user, $addressId, $data) {
            User::where('id', $user->id)->lockForUpdate()->first();

            $address = UserAddress::where('id', $addressId)->lockForUpdate()->firstOrFail();

            if ($address->user_id !== $user->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền chỉnh sửa địa chỉ này.');
            }

            if (! empty($data['is_default'])) {
                $user->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
                $data['is_default'] = true;
            } elseif (isset($data['is_default']) && ! $data['is_default'] && $address->is_default) {
                // If unsetting default, ensure another address becomes default if available
                $next = $user->addresses()->where('id', '!=', $address->id)->latest('id')->first();
                if ($next) {
                    $next->update(['is_default' => true]);
                } else {
                    $data['is_default'] = true; // Cannot unset default on sole address
                }
            }

            $sanitized = UserAddress::sanitizeAddressParts([
                'province_city' => $data['province_city'] ?? $address->province_city,
                'district_ward' => $data['district_ward'] ?? $address->district_ward,
                'street_address' => $data['street_address'] ?? $address->street_address,
            ]);
            foreach (['province_city', 'district_ward', 'street_address'] as $field) {
                if (array_key_exists($field, $data)) {
                    $data[$field] = $sanitized[$field];
                }
            }

            $address->update($data);

            return $address->fresh();
        });
    }

    /**
     * Set an existing address as the user's sole default address.
     *
     * @throws RolePermissionDeniedException
     */
    public function setDefaultAddress(User $user, int $addressId): UserAddress
    {
        return DB::transaction(function () use ($user, $addressId) {
            User::where('id', $user->id)->lockForUpdate()->first();

            $address = UserAddress::where('id', $addressId)->lockForUpdate()->firstOrFail();

            if ($address->user_id !== $user->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền đặt mặc định cho địa chỉ này.');
            }

            $user->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            $address->update(['is_default' => true]);

            return $address->fresh();
        });
    }

    /**
     * Delete an address, promoting next latest address to default if needed.
     *
     * @throws RolePermissionDeniedException
     */
    public function deleteAddress(User $user, int $addressId): void
    {
        DB::transaction(function () use ($user, $addressId) {
            User::where('id', $user->id)->lockForUpdate()->first();

            $address = UserAddress::where('id', $addressId)->lockForUpdate()->firstOrFail();

            if ($address->user_id !== $user->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền xóa địa chỉ này.');
            }

            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $nextAddress = $user->addresses()->latest('id')->first();
                $nextAddress?->update(['is_default' => true]);
            }
        });
    }
}
