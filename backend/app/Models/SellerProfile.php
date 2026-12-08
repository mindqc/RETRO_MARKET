<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SellerProfile extends Model
{
    use HasFactory;

    public const LOW_TRUST_BAN_THRESHOLD = 50.0;

    public const LOW_TRUST_BAN_REASON = 'Tự động khóa do điểm uy tín dưới 50';

    protected $table = 'seller_profiles';

    protected $fillable = [
        'user_id',
        'shop_slug',
        'trust_score',
        'average_rating',
        'review_count',
        'completed_orders_count',
        'total_sales',
        'wallet_balance',
        'escrow_held_balance',
        'auction_default_count',
        'dispute_lost_count',
    ];

    protected function casts(): array
    {
        return [
            'trust_score' => 'decimal:2',
            'average_rating' => 'decimal:2',
            'total_sales' => 'decimal:2',
            'wallet_balance' => 'decimal:2',
            'escrow_held_balance' => 'decimal:2',
            'review_count' => 'integer',
            'completed_orders_count' => 'integer',
            'auction_default_count' => 'integer',
            'dispute_lost_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (self $profile): void {
            if ($profile->trust_score === null || (float) $profile->trust_score >= self::LOW_TRUST_BAN_THRESHOLD) {
                return;
            }

            if (! $profile->user_id) {
                return;
            }

            self::suspendLowTrustUsersByIds([(int) $profile->user_id]);
        });
    }

    /**
     * Synchronize and auto-suspend any active App user whose seller trust_score is below 50.
     */
    public static function syncLowTrustSuspensions(): int
    {
        $lowTrustUserIds = self::query()
            ->whereNotNull('trust_score')
            ->where('trust_score', '<', self::LOW_TRUST_BAN_THRESHOLD)
            ->pluck('user_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($lowTrustUserIds)) {
            return 0;
        }

        return self::suspendLowTrustUsersByIds($lowTrustUserIds);
    }

    /**
     * Suspend active App (non-staff) users by IDs with the standard low-trust reason.
     *
     * @param  array<int, int>  $userIds
     */
    protected static function suspendLowTrustUsersByIds(array $userIds): int
    {
        if (empty($userIds) || ! Schema::hasTable('users')) {
            return 0;
        }

        $staffRoleValues = [
            UserRole::ADMIN->value,
            UserRole::MODERATOR->value,
            UserRole::SUPPORT->value,
        ];

        $updatePayload = [
            'status' => UserStatus::SUSPENDED->value,
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('users', 'status_reason')) {
            $updatePayload['status_reason'] = self::LOW_TRUST_BAN_REASON;
        }

        return DB::table('users')
            ->whereIn('id', $userIds)
            ->where('status', UserStatus::ACTIVE->value)
            ->whereNotIn('role', $staffRoleValues)
            ->update($updatePayload);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
