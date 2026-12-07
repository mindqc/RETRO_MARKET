<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Seed the default Filament Admin user account.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@izithrift.vn'],
            [
                'display_name' => 'Admin izithrift',
                'password_hash' => Hash::make('12345678'),
                'role' => UserRole::ADMIN,
                'status' => UserStatus::ACTIVE,
            ]
        );
    }
}
