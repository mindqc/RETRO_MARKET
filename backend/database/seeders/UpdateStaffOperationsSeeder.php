<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UpdateStaffOperationsSeeder extends Seeder
{
    /**
     * Remove legacy local demo staff accounts safely and upsert the new operations staff account.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $legacyEmails = [
                'moderator@izithrift.local',
                'support@izithrift.local',
            ];

            $legacyUserIds = DB::table('users')
                ->whereIn('email', $legacyEmails)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (! empty($legacyUserIds)) {
                $fallbackAdminId = DB::table('users')
                    ->where('email', 'admin@izithrift.vn')
                    ->whereNotIn('id', $legacyUserIds)
                    ->value('id');

                if (! $fallbackAdminId) {
                    $fallbackAdminId = DB::table('users')
                        ->where('role', UserRole::ADMIN->value)
                        ->whereNotIn('id', $legacyUserIds)
                        ->orderBy('id')
                        ->value('id');
                }

                $fallbackAdminId = $fallbackAdminId ? (int) $fallbackAdminId : null;

                // Clear or reassign foreign keys on disputes before deleting legacy staff users
                if (Schema::hasTable('disputes')) {
                    $disputeColumns = Schema::getColumnListing('disputes');
                    foreach (['assigned_support_id', 'assigned_to', 'assigned_admin_id', 'admin_id', 'resolved_by_admin_id'] as $col) {
                        if (in_array($col, $disputeColumns, true)) {
                            DB::table('disputes')
                                ->whereIn($col, $legacyUserIds)
                                ->update([$col => $fallbackAdminId]);
                        }
                    }
                }

                // Reassign or clean up other potential FK references to avoid PostgreSQL constraint errors
                $reassignMap = [
                    'dispute_evidences' => ['uploader_id'],
                    'audit_logs' => ['actor_id', 'user_id'],
                    'products' => ['approved_by', 'moderated_by', 'reviewed_by', 'moderator_id'],
                    'reports' => ['assigned_to', 'resolved_by', 'reviewed_by', 'admin_id', 'moderator_id'],
                    'moderation_reports' => ['assigned_to', 'resolved_by', 'reviewed_by', 'admin_id', 'moderator_id'],
                    'auctions' => ['cancelled_by', 'cancelled_by_id'],
                    'orders' => ['cancelled_by_id'],
                ];

                foreach ($reassignMap as $table => $columns) {
                    if (! Schema::hasTable($table)) {
                        continue;
                    }
                    $tableColumns = Schema::getColumnListing($table);
                    foreach ($columns as $col) {
                        if (in_array($col, $tableColumns, true)) {
                            DB::table($table)
                                ->whereIn($col, $legacyUserIds)
                                ->update([$col => $fallbackAdminId]);
                        }
                    }
                }

                $deleteOwnedTables = [
                    'notifications',
                    'user_profiles',
                    'seller_profiles',
                    'wallets',
                    'addresses',
                    'sessions',
                ];

                foreach ($deleteOwnedTables as $table) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, 'user_id')) {
                        DB::table($table)
                            ->whereIn('user_id', $legacyUserIds)
                            ->delete();
                    }
                }

                if (Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')
                        ->where('tokenable_type', User::class)
                        ->whereIn('tokenable_id', $legacyUserIds)
                        ->delete();
                }

                DB::table('users')
                    ->whereIn('id', $legacyUserIds)
                    ->delete();
            }

            $userColumns = Schema::getColumnListing('users');
            $candidateAttributes = [
                'display_name' => 'Phạm Công Đoàn',
                'name' => 'Phạm Công Đoàn',
                'full_name' => 'Phạm Công Đoàn',
                'phone' => '0901234504',
                'password' => Hash::make('12345678'),
                'role' => UserRole::MODERATOR,
                'status' => UserStatus::ACTIVE,
                'email_verified_at' => now(),
            ];

            $attributes = array_intersect_key($candidateAttributes, array_flip($userColumns));

            User::unguarded(function () use ($attributes): void {
                User::updateOrCreate(
                    ['email' => 'phamcongdoan@izithrift.vn'],
                    $attributes
                );
            });
        });
    }
}
