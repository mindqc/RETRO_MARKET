<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillPendingVerificationSeeder extends Seeder
{
    /**
     * Ảnh chụp cận chi tiết/tem nhãn sản phẩm hợp lệ cho cột `label_image_url`.
     *
     * @var array<int, string>
     */
    private const LABEL_IMAGES = [
        'https://images.unsplash.com/photo-1558769132-cb1aea458c5e?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1489987707025-afc232f7ea0f?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1576995853123-5a10305d93c0?auto=format&fit=crop&w=900&q=80',
    ];

    /**
     * Ảnh chụp xác thực thực tế chống ảnh mạng cho cột `verification_image_url`.
     *
     * @var array<int, string>
     */
    private const VERIFICATION_IMAGES = [
        'https://images.unsplash.com/photo-1556905055-8f358a7a47b2?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1512436991641-6745cdb1723f?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=900&q=80',
    ];

    /**
     * Bổ sung đầy đủ hồ sơ xác thực (`label_image_url`, `verification_image_url`, `authenticity_committed = true`)
     * cho toàn bộ sản phẩm đang ở trạng thái chờ kiểm duyệt (`PENDING`) trong bảng `products`.
     */
    public function run(): void
    {
        if (! Schema::hasTable('products')) {
            $this->command?->warn('Không tìm thấy bảng products. Bỏ qua BackfillPendingVerificationSeeder.');
            return;
        }

        $columns = array_flip(Schema::getColumnListing('products'));
        $hasLabel = isset($columns['label_image_url']);
        $hasVerification = isset($columns['verification_image_url']);
        $hasCommitted = isset($columns['authenticity_committed']);

        if (! $hasLabel && ! $hasVerification && ! $hasCommitted) {
            $this->command?->warn('Bảng products không có cột xác thực để cập nhật.');
            return;
        }

        $selectColumns = ['id'];
        if ($hasLabel) {
            $selectColumns[] = 'label_image_url';
        }
        if ($hasVerification) {
            $selectColumns[] = 'verification_image_url';
        }
        if ($hasCommitted) {
            $selectColumns[] = 'authenticity_committed';
        }

        $query = DB::table('products')
            ->whereIn('status', ['PENDING', 'PENDING_REVIEW'])
            ->where(function ($subQuery) use ($hasLabel, $hasVerification, $hasCommitted): void {
                if ($hasLabel) {
                    $subQuery->orWhereNull('label_image_url')->orWhere('label_image_url', '');
                }
                if ($hasVerification) {
                    $subQuery->orWhereNull('verification_image_url')->orWhere('verification_image_url', '');
                }
                if ($hasCommitted) {
                    $subQuery->orWhereNull('authenticity_committed')->orWhere('authenticity_committed', false);
                }
            })
            ->orderBy('id');

        if (isset($columns['deleted_at'])) {
            $query->whereNull('deleted_at');
        }

        $pendingProducts = $query->get($selectColumns);

        if ($pendingProducts->isEmpty()) {
            $this->command?->info('Tất cả sản phẩm PENDING hiện có đã đầy đủ hồ sơ xác thực.');
            return;
        }

        $now = now();
        $updatedCount = 0;

        DB::transaction(function () use (
            $pendingProducts,
            $columns,
            $hasLabel,
            $hasVerification,
            $hasCommitted,
            $now,
            &$updatedCount
        ): void {
            foreach ($pendingProducts as $index => $product) {
                $updatePayload = [];

                if ($hasLabel && trim((string) ($product->label_image_url ?? '')) === '') {
                    $updatePayload['label_image_url'] = self::LABEL_IMAGES[$index % count(self::LABEL_IMAGES)];
                }

                if ($hasVerification && trim((string) ($product->verification_image_url ?? '')) === '') {
                    $updatePayload['verification_image_url'] = self::VERIFICATION_IMAGES[$index % count(self::VERIFICATION_IMAGES)];
                }

                if ($hasCommitted && ! filter_var($product->authenticity_committed ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $updatePayload['authenticity_committed'] = true;
                }

                if (! empty($updatePayload)) {
                    if (isset($columns['updated_at'])) {
                        $updatePayload['updated_at'] = $now;
                    }

                    DB::table('products')
                        ->where('id', $product->id)
                        ->update($updatePayload);

                    $updatedCount++;
                }
            }
        });

        $this->command?->info(
            "BackfillPendingVerificationSeeder hoàn tất: đã bổ sung hồ sơ xác thực cho {$updatedCount} sản phẩm PENDING."
        );
    }
}
