<?php

namespace Database\Seeders;

use App\Models\Dispute;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UpdateStaffAndDisputeDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userColumns = Schema::hasTable('users') ? Schema::getColumnListing('users') : [];
        $activeStatus = $this->resolveUserStatus();

        $staffSpecs = [
            [
                'display_name' => 'Độ Mixi',
                'email' => 'domixi@izithrift.vn',
                'role' => $this->resolveUserRole(['admin', 'moderator', 'support']),
                'phone' => '0901234501',
            ],
            [
                'display_name' => 'Tú Sena',
                'email' => 'tusena@izithrift.vn',
                'role' => $this->resolveUserRole(['moderator', 'support', 'admin']),
                'phone' => '0901234502',
            ],
            [
                'display_name' => 'Minh TK',
                'email' => 'minhtk@izithrift.vn',
                'role' => $this->resolveUserRole(['support', 'moderator', 'admin']),
                'phone' => '0901234503',
            ],
        ];

        $staffByEmail = [];

        foreach ($staffSpecs as $spec) {
            $candidateAttributes = [
                'display_name' => $spec['display_name'],
                'name' => $spec['display_name'],
                'full_name' => $spec['display_name'],
                'password' => Hash::make('12345678'),
                'role' => $spec['role'],
                'status' => $activeStatus,
                'phone' => $spec['phone'],
                'email_verified_at' => now('Asia/Ho_Chi_Minh'),
            ];

            $userData = array_intersect_key($candidateAttributes, array_flip($userColumns));

            $staffUser = User::unguarded(function () use ($spec, $userData): User {
                return User::updateOrCreate(
                    ['email' => $spec['email']],
                    $userData
                );
            });

            $staffByEmail[$spec['email']] = $staffUser;
        }

        // Update dispute DSP-2026-0001 (Đồng Hồ Điện Tử Casio A168W)
        $dispute = Dispute::with(['order.items.product.primaryImage', 'evidences'])
            ->where('dispute_code', 'DSP-2026-0001')
            ->first();

        if (! $dispute) {
            $this->command?->warn('Không tìm thấy hồ sơ khiếu nại DSP-2026-0001.');

            return;
        }

        $doMixi = $staffByEmail['domixi@izithrift.vn'] ?? null;

        $buyerStatement = 'Mặt kính đồng hồ có vết xước sâu ở góc phải và đèn nền không sáng, không hề được mô tả trong thông tin lỗi sản phẩm.';
        $buyerEvidenceNote = 'Ảnh chụp cận cảnh vết xước mặt kính và đồng hồ khi bấm nút đèn nền không sáng.';
        $sellerEvidenceNote = 'Hình ảnh đồng hồ hoạt động bình thường trên khay trước khi đóng hộp chống sốc gửi khách.';

        $watchPrimaryImage = $dispute->order?->items?->first()?->product?->primaryImage?->image_url
            ?? 'https://images.pexels.com/photos/1136591/pexels-photo-1136591.jpeg?auto=compress&cs=tinysrgb&w=800';
        $watchSecondaryImage = 'https://images.pexels.com/photos/29325644/pexels-photo-29325644.jpeg?auto=compress&cs=tinysrgb&w=800';

        // 1. Update dispute record fields & assign Độ Mixi
        $disputeTable = $dispute->getTable();
        $disputeColumns = Schema::getColumnListing($disputeTable);

        $disputeUpdates = [];
        foreach (['description', 'buyer_statement', 'buyer_reason', 'reason_detail', 'reason_description', 'details'] as $descColumn) {
            if (in_array($descColumn, $disputeColumns, true)) {
                $disputeUpdates[$descColumn] = $buyerStatement;
            }
        }

        if ($doMixi) {
            $assignedColumnSet = false;
            foreach (['assigned_support_id', 'assigned_to', 'admin_id'] as $assignColumn) {
                if (in_array($assignColumn, $disputeColumns, true)) {
                    $disputeUpdates[$assignColumn] = $doMixi->id;
                    $assignedColumnSet = true;
                }
            }

            if (! $assignedColumnSet) {
                foreach (['resolved_by', 'resolved_by_admin_id'] as $fallbackColumn) {
                    if (in_array($fallbackColumn, $disputeColumns, true)) {
                        $disputeUpdates[$fallbackColumn] = $doMixi->id;
                    }
                }
            }
        }

        if ($disputeUpdates !== []) {
            Dispute::unguarded(function () use ($dispute, $disputeUpdates): void {
                $dispute->fill($disputeUpdates);
                $dispute->save();
            });
        }

        // 2. Update dispute evidences for buyer & seller to match the Casio A168W watch
        $evidenceModel = $dispute->evidences()->getModel();
        $evidenceTable = $evidenceModel->getTable();
        if (! Schema::hasTable($evidenceTable)) {
            return;
        }

        $evidenceColumns = Schema::getColumnListing($evidenceTable);
        $evidences = $dispute->evidences()->orderBy('id')->get();

        $hasBuyerEvidence = false;
        $hasSellerEvidence = false;

        foreach ($evidences as $evidence) {
            $uploaderId = $evidence->uploaded_by ?? $evidence->uploader_id ?? $evidence->user_id ?? null;
            $typeLabel = strtoupper((string) ($evidence->evidence_type ?? $evidence->type ?? $evidence->submitted_by_role ?? $evidence->party ?? ''));

            $isBuyer = ($uploaderId !== null && (int) $uploaderId === (int) $dispute->buyer_id)
                || str_contains($typeLabel, 'BUYER');
            $isSeller = ! $isBuyer && (
                ($uploaderId !== null && (int) $uploaderId === (int) $dispute->seller_id)
                || str_contains($typeLabel, 'SELLER')
            );

            if ($isBuyer) {
                $hasBuyerEvidence = true;
                $this->updateEvidenceRow($evidenceTable, $evidenceColumns, $evidence->id, $buyerEvidenceNote, $watchPrimaryImage);
            } elseif ($isSeller) {
                $hasSellerEvidence = true;
                $this->updateEvidenceRow($evidenceTable, $evidenceColumns, $evidence->id, $sellerEvidenceNote, $watchSecondaryImage);
            }
        }

        if (! $hasBuyerEvidence) {
            $this->insertEvidenceRow(
                table: $evidenceTable,
                columns: $evidenceColumns,
                disputeId: $dispute->id,
                uploaderId: $dispute->buyer_id,
                partyType: 'BUYER_EVIDENCE',
                note: $buyerEvidenceNote,
                imageUrl: $watchPrimaryImage
            );
        }

        if (! $hasSellerEvidence) {
            $this->insertEvidenceRow(
                table: $evidenceTable,
                columns: $evidenceColumns,
                disputeId: $dispute->id,
                uploaderId: $dispute->seller_id,
                partyType: 'SELLER_RESPONSE',
                note: $sellerEvidenceNote,
                imageUrl: $watchSecondaryImage
            );
        }
    }

    private function updateEvidenceRow(
        string $table,
        array $columns,
        int $evidenceId,
        string $note,
        string $imageUrl
    ): void {
        $updates = [];

        foreach (['message_note', 'description', 'note', 'content'] as $noteColumn) {
            if (in_array($noteColumn, $columns, true)) {
                $updates[$noteColumn] = $note;
            }
        }

        foreach (['image_url', 'file_url', 'media_url', 'attachment_url', 'evidence_url'] as $urlColumn) {
            if (in_array($urlColumn, $columns, true)) {
                $updates[$urlColumn] = $imageUrl;
            }
        }

        if (in_array('updated_at', $columns, true)) {
            $updates['updated_at'] = now('Asia/Ho_Chi_Minh');
        }

        if ($updates !== []) {
            DB::table($table)->where('id', $evidenceId)->update($updates);
        }
    }

    private function insertEvidenceRow(
        string $table,
        array $columns,
        int $disputeId,
        ?int $uploaderId,
        string $partyType,
        string $note,
        string $imageUrl
    ): void {
        $now = now('Asia/Ho_Chi_Minh');
        $candidate = [
            'dispute_id' => $disputeId,
            'uploaded_by' => $uploaderId,
            'uploader_id' => $uploaderId,
            'user_id' => $uploaderId,
            'evidence_type' => $partyType,
            'type' => $partyType,
            'party' => str_starts_with($partyType, 'BUYER') ? 'BUYER' : 'SELLER',
            'submitted_by_role' => str_starts_with($partyType, 'BUYER') ? 'BUYER' : 'SELLER',
            'message_note' => $note,
            'description' => $note,
            'note' => $note,
            'content' => $note,
            'image_url' => $imageUrl,
            'file_url' => $imageUrl,
            'media_url' => $imageUrl,
            'attachment_url' => $imageUrl,
            'evidence_url' => $imageUrl,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $insertData = array_intersect_key($candidate, array_flip($columns));
        if ($insertData !== []) {
            DB::table($table)->insert($insertData);
        }
    }

    private function resolveUserRole(array $preferred): string
    {
        if (enum_exists(\App\Enums\UserRole::class) && is_subclass_of(\App\Enums\UserRole::class, \BackedEnum::class)) {
            $caseMap = [];
            foreach (\App\Enums\UserRole::cases() as $case) {
                $caseMap[strtolower((string) $case->value)] = (string) $case->value;
            }

            foreach ($preferred as $candidate) {
                if (isset($caseMap[strtolower($candidate)])) {
                    return $caseMap[strtolower($candidate)];
                }
            }
        }

        return $preferred[0];
    }

    private function resolveUserStatus(): string
    {
        if (enum_exists(\App\Enums\UserStatus::class) && is_subclass_of(\App\Enums\UserStatus::class, \BackedEnum::class)) {
            foreach (\App\Enums\UserStatus::cases() as $case) {
                if (strtoupper((string) $case->value) === 'ACTIVE') {
                    return (string) $case->value;
                }
            }
        }

        return 'ACTIVE';
    }
}
