<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAddress extends Model
{
    use HasFactory;

    protected $table = 'user_addresses';

    protected $fillable = [
        'user_id',
        'recipient_name',
        'recipient_phone',
        'province_city',
        'district_ward',
        'street_address',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getFullAddressAttribute(): string
    {
        return self::buildFullAddress(
            $this->street_address,
            $this->district_ward,
            $this->province_city
        );
    }

    /**
     * Join street_address, district_ward, and province_city without duplicating repeated ward/district/city segments.
     */
    public static function buildFullAddress(?string $streetAddress, ?string $districtWard, ?string $provinceCity): string
    {
        $rawFields = [$streetAddress, $districtWard, $provinceCity];
        $keptSegments = [];
        $seenNormalized = [];

        foreach ($rawFields as $field) {
            if ($field === null || trim($field) === '') {
                continue;
            }

            $parts = preg_split('/\s*,\s*/u', trim($field)) ?: [];
            foreach ($parts as $part) {
                $clean = trim($part, " \t\n\r\0\x0B,");
                if ($clean === '') {
                    continue;
                }

                $normalized = self::normalizeAddressToken($clean);
                if ($normalized === '' || isset($seenNormalized[$normalized])) {
                    continue;
                }

                $seenNormalized[$normalized] = true;
                $keptSegments[] = $clean;
            }
        }

        return implode(', ', $keptSegments);
    }

    /**
     * Clean street_address & district_ward so they do not redundantly repeat district_ward / province_city suffixes.
     */
    public static function sanitizeAddressParts(array $data): array
    {
        $province = isset($data['province_city']) ? trim((string) $data['province_city']) : '';
        $districtWard = isset($data['district_ward']) ? trim((string) $data['district_ward']) : '';
        $street = isset($data['street_address']) ? trim((string) $data['street_address']) : '';

        $provinceTokens = self::extractNormalizedTokens($province);

        if ($districtWard !== '') {
            $districtParts = self::filterDuplicateTokens($districtWard, $provinceTokens);
            $districtWard = ! empty($districtParts) ? implode(', ', $districtParts) : $districtWard;
            $data['district_ward'] = $districtWard;
        }

        $excludedForStreet = array_merge(
            $provinceTokens,
            self::extractNormalizedTokens($districtWard)
        );

        if ($street !== '') {
            $streetParts = self::filterDuplicateTokens($street, $excludedForStreet);
            $street = ! empty($streetParts) ? implode(', ', $streetParts) : $street;
            $data['street_address'] = $street;
        }

        if ($province !== '') {
            $data['province_city'] = $province;
        }

        return $data;
    }

    protected static function extractNormalizedTokens(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        $tokens = [];
        $parts = preg_split('/\s*,\s*/u', trim($value)) ?: [];
        foreach ($parts as $part) {
            $norm = self::normalizeAddressToken($part);
            if ($norm !== '') {
                $tokens[$norm] = true;
            }
        }

        return $tokens;
    }

    protected static function filterDuplicateTokens(string $value, array $excludedTokens): array
    {
        $parts = preg_split('/\s*,\s*/u', trim($value)) ?: [];
        $kept = [];
        $seen = [];

        foreach ($parts as $part) {
            $clean = trim($part, " \t\n\r\0\x0B,");
            if ($clean === '') {
                continue;
            }

            $norm = self::normalizeAddressToken($clean);
            if ($norm === '' || isset($excludedTokens[$norm]) || isset($seen[$norm])) {
                continue;
            }

            $seen[$norm] = true;
            $kept[] = $clean;
        }

        return $kept;
    }

    protected static function normalizeAddressToken(string $part): string
    {
        $clean = trim($part, " \t\n\r\0\x0B,.");
        $clean = preg_replace('/[\s\.]+/u', ' ', $clean) ?? $clean;

        return mb_strtolower(trim($clean), 'UTF-8');
    }
}
