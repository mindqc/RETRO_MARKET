<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SyncProductBrandsDemoSeeder extends Seeder
{
    /**
     * Safely sync products.brand_id based on product title keywords without deleting any product.
     */
    public function run(): void
    {
        $brandMap = [];
        $brands = DB::table('brands')->select(['id', 'name'])->get();

        foreach ($brands as $brand) {
            $normalizedName = $this->normalizeText((string) $brand->name);
            if ($normalizedName !== '') {
                $brandMap[$normalizedName] = (int) $brand->id;
            }
        }

        if ($brandMap === []) {
            $this->command?->warn('Khong tim thay thuong hieu nao trong bang brands. Bo qua cap nhat.');

            return;
        }

        $updatedCount = 0;
        $scannedCount = 0;
        $skippedNoBrandCount = 0;

        DB::table('products')
            ->select(['id', 'title', 'brand_id'])
            ->orderBy('id')
            ->chunkById(200, function ($products) use (
                $brandMap,
                &$updatedCount,
                &$scannedCount,
                &$skippedNoBrandCount
            ): void {
                foreach ($products as $product) {
                    $scannedCount++;
                    $targetBrandName = $this->resolveTargetBrandName((string) ($product->title ?? ''));
                    $targetBrandId = $this->findBrandId($brandMap, $targetBrandName);

                    if ($targetBrandId === null) {
                        $skippedNoBrandCount++;
                        continue;
                    }

                    if ((int) ($product->brand_id ?? 0) === $targetBrandId) {
                        continue;
                    }

                    DB::table('products')
                        ->where('id', $product->id)
                        ->update([
                            'brand_id' => $targetBrandId,
                            'updated_at' => now(),
                        ]);

                    $updatedCount++;
                }
            });

        $this->command?->info(
            "SyncProductBrandsDemoSeeder hoan tat: da quet {$scannedCount} san pham, cap nhat {$updatedCount} san pham (bo qua {$skippedNoBrandCount} do chua co thuong hieu tuong ung)."
        );
    }

    /**
     * Match explicit brand names first, then fall back to product group keywords.
     */
    private function resolveTargetBrandName(string $title): string
    {
        $normalized = $this->normalizeText($title);

        // Priority 1: Explicit brand keywords
        if ($this->containsAny($normalized, ['casio'])) {
            return 'Casio Retro';
        }
        if ($this->containsAny($normalized, ['seiko', 'citizen'])) {
            return 'Seiko Automatic';
        }
        if ($this->containsAny($normalized, ['olympus', 'sony'])) {
            return 'Olympus Film';
        }
        if ($this->containsAny($normalized, ['levi'])) {
            return "Levi's Vintage";
        }
        if ($this->containsAny($normalized, ['martens'])) {
            return 'Dr. Martens Classic';
        }
        if ($this->containsAny($normalized, ['coach'])) {
            return 'Coach Vintage';
        }
        if ($this->containsAny($normalized, ['burberry'])) {
            return "Burberrys' (Archive)";
        }

        // Priority 2: Product group keywords
        if ($this->containsAny($normalized, ['đồng hồ'])) {
            return 'Seiko Automatic';
        }
        if ($this->containsAny($normalized, ['máy ảnh', 'film', 'cassette', 'walkman', 'đĩa than'])) {
            return 'Olympus Film';
        }
        if ($this->containsAny($normalized, ['denim', 'jean'])) {
            return "Levi's Vintage";
        }
        if ($this->containsAny($normalized, ['boot', 'giày', 'loafer'])) {
            return 'Dr. Martens Classic';
        }
        if ($this->containsAny($normalized, ['túi', 'balo', 'tote', 'ví da'])) {
            return 'Coach Vintage';
        }
        if ($this->containsAny($normalized, ['măng tô', 'khoác', 'varsity', 'cardigan', 'len', 'váy'])) {
            return "Burberrys' (Archive)";
        }

        // Priority 3: Remaining items (handmade, accessories, scarves, hats, etc.)
        return 'Handmade Archive';
    }

    /**
     * @param  array<string, int>  $brandMap
     */
    private function findBrandId(array $brandMap, string $brandName): ?int
    {
        $key = $this->normalizeText($brandName);

        return $brandMap[$key] ?? null;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function containsAny(string $haystack, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (str_contains($haystack, $this->normalizeText($keyword))) {
                return true;
            }
        }

        return false;
    }

    private function normalizeText(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($trimmed, \Normalizer::FORM_C);
            if (is_string($normalized)) {
                $trimmed = $normalized;
            }
        }

        return mb_strtolower($trimmed, 'UTF-8');
    }
}
