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
        $legacyEmails = [
            'moderator@izithrift.local',
            'support@izithrift.local',
        ];

        $oldIds = DB::table('users')
            ->whereIn('email', $legacyEmails)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if (! empty($oldIds)) {
            $adminId = DB::table('users')
                ->whereIn('email', ['admin@izithrift.vn', 'admin@izithrift.local'])
                ->whereNotIn('id', $oldIds)
                ->orderByRaw("CASE WHEN email = 'admin@izithrift.vn' THEN 0 ELSE 1 END")
                ->value('id');

            if (! $adminId) {
                $adminId = DB::table('users')
                    ->where('role', UserRole::ADMIN->value)
                    ->whereNotIn('id', $oldIds)
                    ->orderBy('id')
                    ->value('id');
            }

            $adminId = $adminId ? (int) $adminId : null;

            // Delete cart_items belonging to legacy users' carts before deleting carts
            if (Schema::hasTable('carts') && Schema::hasColumn('carts', 'user_id')) {
                $oldCartIds = DB::table('carts')
                    ->whereIn('user_id', $oldIds)
                    ->pluck('id')
                    ->all();

                if (! empty($oldCartIds) && Schema::hasTable('cart_items') && Schema::hasColumn('cart_items', 'cart_id')) {
                    DB::table('cart_items')
                        ->whereIn('cart_id', $oldCartIds)
                        ->delete();
                }

                DB::table('carts')
                    ->whereIn('user_id', $oldIds)
                    ->delete();
            }

            $personalTables = [
                'user_profiles',
                'seller_profiles',
                'personal_access_tokens',
                'notifications',
                'carts',
                'favorites',
                'follows',
                'user_addresses',
            ];

            $foreignKeys = DB::select("
                SELECT DISTINCT
                    kcu.table_name,
                    kcu.column_name
                FROM information_schema.table_constraints AS tc
                INNER JOIN information_schema.key_column_usage AS kcu
                    ON tc.constraint_name = kcu.constraint_name
                    AND tc.table_schema = kcu.table_schema
                INNER JOIN information_schema.constraint_column_usage AS ccu
                    ON ccu.constraint_name = tc.constraint_name
                    AND ccu.table_schema = tc.table_schema
                WHERE tc.constraint_type = 'FOREIGN KEY'
                    AND tc.table_schema = current_schema()
                    AND ccu.table_name = 'users'
                    AND ccu.column_name = 'id'
            ");

            foreach ($foreignKeys as $fk) {
                $table = (string) $fk->table_name;
                $col = (string) $fk->column_name;

                if ($table === 'users' && $col === 'id') {
                    continue;
                }

                if (in_array($table, $personalTables, true)) {
                    DB::table($table)
                        ->whereIn($col, $oldIds)
                        ->delete();
                } else {
                    try {
                        DB::table($table)
                            ->whereIn($col, $oldIds)
                            ->update([$col => $adminId]);
                    } catch (\Throwable $e) {
                        DB::table($table)
                            ->whereIn($col, $oldIds)
                            ->delete();
                    }
                }
            }

            // Clean up polymorphic Sanctum tokens not enforced by a DB foreign key
            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->whereIn('tokenable_id', $oldIds)
                    ->delete();
            }

            DB::table('users')
                ->whereIn('id', $oldIds)
                ->delete();
        }

        $now = now();
        $userColumns = Schema::getColumnListing('users');
        $hashedPassword = Hash::make('12345678');

        $candidateAttributes = [
            'display_name' => 'Phạm Công Đoàn',
            'name' => 'Phạm Công Đoàn',
            'full_name' => 'Phạm Công Đoàn',
            'phone' => '0901234504',
            'password_hash' => $hashedPassword,
            'password' => $hashedPassword,
            'role' => UserRole::MODERATOR->value,
            'status' => UserStatus::ACTIVE->value,
            'email_verified_at' => $now,
            'updated_at' => $now,
        ];

        $attributes = array_intersect_key($candidateAttributes, array_flip($userColumns));

        $exists = DB::table('users')
            ->where('email', 'phamcongdoan@izithrift.vn')
            ->exists();

        if (! $exists && in_array('created_at', $userColumns, true)) {
            $attributes['created_at'] = $now;
        }

        DB::table('users')->updateOrInsert(
            ['email' => 'phamcongdoan@izithrift.vn'],
            $attributes
        );
    }
}
