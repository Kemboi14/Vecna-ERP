<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Central database seed: subscription plans, platform roles and the first super admin.
 *
 * The super admin password comes from SUPER_ADMIN_PASSWORD; if unset, a random
 * password is generated and printed once.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SubscriptionPlanSeeder::class,
            RolesAndPermissionsSeeder::class,
        ]);

        $email = env('SUPER_ADMIN_EMAIL', 'admin@vecna.test');

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        $password = env('SUPER_ADMIN_PASSWORD') ?: Str::password(16, symbols: false);

        $user = User::create([
            'name' => 'Vecna Administrator',
            'email' => $email,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $user->assignRole(User::SUPER_ADMIN);

        if (! env('SUPER_ADMIN_PASSWORD')) {
            $this->command?->warn("Super admin created: {$email} / {$password} (change it after first login).");
        }
    }
}
